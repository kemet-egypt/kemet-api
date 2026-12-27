<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// The three helpers that used to run as Supabase edge functions: the trip assistant, the chat
// translator and the LiveKit voice token. They live here now so nothing on the live site depends on
// the Supabase project any more.
//
// Keys are environment variables (GROQ_API_KEY, LIVEKIT_URL, LIVEKIT_API_KEY, LIVEKIT_API_SECRET,
// LIVEKIT_AGENT_NAME). Nothing secret is in this file or in the repo.
class AiController extends Controller
{
    private const CHAT_MODEL = 'openai/gpt-oss-120b';
    private const VISION_MODEL = 'qwen/qwen3.8-27b';

    // A user has to say one of these before the assistant is allowed to create a booking.
    private const CONFIRM = '/(book|confirm|yes|yeah|yep|ok|okay|go ahead|do it|sure|احجز|أكد|اكد|تمام|نعم|ايوه|أيوه|موافق|يلا)/iu';

    // ---------------------------------------------------------------- trip assistant
    //
    // POST /api/ai/chat  { messages: [{role, text}], lang, image }
    // Reads the live catalogue on every call, so prices are never invented. The model may only call
    // create_booking, and the total always comes from BookingService::checkout.
    public function chat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'messages' => 'array',
            'messages.*.role' => 'required|string',
            'messages.*.text' => 'required|string',
            'lang' => 'nullable|string|max:5',
            'image' => 'nullable|string',
        ]);

        $lang = ($data['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';
        $messages = $data['messages'] ?? [];
        $image = (string) ($data['image'] ?? '');
        $user = $request->user();

        $rows = DB::table('listings')
            ->where('active', true)
            ->limit(80)
            ->get(['id', 'kind', 'title', 'city', 'price_usd', 'price_unit', 'rating_avg', 'attributes']);

        $language = $lang === 'ar' ? 'Arabic (Egyptian-friendly, clear)' : "the user's language";
        $last = Str::limit((string) ($messages[count($messages) - 1]['text'] ?? ''), 800, '');

        // A photo of a place: the vision model names it, then we tie it to live services.
        if ($image !== '' && str_starts_with($image, 'data:image/') && strlen($image) < 3500000) {
            $v = $this->groq([
                'model' => self::VISION_MODEL,
                'temperature' => 0.2,
                'max_tokens' => 700,
                'messages' => [
                    ['role' => 'system', 'content' => "You are a knowledgeable Egypt travel guide. The user sends a photo taken in Egypt. Identify the temple, monument, site or place if you can. If you are not sure, say so and give your best guess. Then give a short, interesting description (history, what to see, best time to visit, one tip). Answer in $language. No more than 150 words."],
                    ['role' => 'user', 'content' => [
                        ['type' => 'text', 'text' => $last !== '' ? $last : ($lang === 'ar' ? 'ما هذا المكان؟' : 'What is this place?')],
                        ['type' => 'image_url', 'image_url' => ['url' => $image]],
                    ]],
                ],
            ]);

            $text = $v['choices'][0]['message']['content'] ?? ($lang === 'ar'
                ? 'لم أستطع تحليل الصورة. جرّب صورة أوضح.'
                : 'I could not read that photo. Try a clearer one.');

            $hint = $rows->filter(function ($r) use ($text) {
                return $r->price_usd != null && $r->city && str_contains(mb_strtolower($text), mb_strtolower($r->city));
            })->take(3);

            if ($hint->count()) {
                $text .= $lang === 'ar' ? "\n\nخدمات قريبة على كيميت:\n" : "\n\nNearby on Kemet:\n";
                foreach ($hint as $r) {
                    $text .= "- [{$r->title}](listing.html?id={$r->id}) - \${$r->price_usd} {$r->price_unit}\n";
                }
            }

            return response()->json(['text' => $text]);
        }

        $catalog = $rows->map(fn ($r) => $r->id.' | '.$r->kind.' | '.$r->title.' | '.$r->city.' | $'.$r->price_usd.' '.($r->price_unit ?? '')
            .' | rating '.($r->rating_avg ?? 'n/a').(($this->attr($r->attributes)['sample'] ?? false) ? ' | sample' : ''))->implode("\n");

        $system = "You are Kemet's trip planning assistant for Egypt. Answer in $language. Today is ".now()->toDateString().'. '
            .'Use ONLY the live catalog below for prices and availability; never invent a price or a listing. Prices are in USD. '
            .'When suggesting a service, give its title, city and price, and link it as [title](listing.html?id=<id>). Keep answers short. Use plain text, simple bullet lists and **bold** only: no tables, no HTML. '
            .'TRIP PLANNING: if the user wants a trip suggestion, ask how many people, how many days and their preferences (budget, hotel, car, guide, activities) if not yet known. Then propose a day-by-day plan with the catalog items, each with its price, an estimated subtotal, and ask "Shall I book it?". Tell the user a 10% platform service fee is added at checkout, so the final total is higher than the subtotal; the exact total is shown after booking. '
            .'BOOKING: only after the user clearly confirms (for example "book it"), call create_booking with the exact listing ids and dates from your proposal. '
            .($user ? 'The user is signed in.' : 'The user is NOT signed in: tell them to sign in or sign up first, then ask again; do not call create_booking.').' '
            ."After the tool succeeds, do not quote order ids; say briefly that the booking was created and payment is the next step; the screen shows the real total and a Pay button.\nLIVE CATALOG:\n".$catalog;

        $msgs = [['role' => 'system', 'content' => $system]];
        foreach (array_slice($messages, -14) as $m) {
            $msgs[] = ['role' => ($m['role'] ?? '') === 'bot' ? 'assistant' : 'user', 'content' => Str::limit((string) $m['text'], 1500, '')];
        }

        $booking = null;

        for ($round = 0; $round < 3; $round++) {
            $j = $this->groq([
                'model' => self::CHAT_MODEL,
                'messages' => $msgs,
                'tools' => $this->tools(),
                'temperature' => 0.3,
                'max_tokens' => 1400,
                'reasoning_effort' => 'low',
            ]);

            $m = $j['choices'][0]['message'] ?? null;
            if (! $m) {
                return response()->json(['text' => 'Sorry, I could not answer that right now.']);
            }

            if (empty($m['tool_calls'])) {
                return response()->json(['text' => $m['content'] ?: 'Sorry, I could not answer that right now.', 'booking' => $booking]);
            }

            $msgs[] = ['role' => 'assistant', 'content' => $m['content'] ?? '', 'tool_calls' => $m['tool_calls']];

            foreach ($m['tool_calls'] as $tc) {
                try {
                    $out = $this->createBooking($user, $rows->all(), json_decode($tc['function']['arguments'] ?? '{}', true) ?: [], $last);
                    if (! empty($out['order_id'])) {
                        $booking = $out;
                    }
                } catch (\Throwable $e) {
                    $out = ['error' => $e->getMessage()];
                }
                $msgs[] = ['role' => 'tool', 'tool_call_id' => $tc['id'], 'content' => json_encode($out)];
            }
        }

        return response()->json(['text' => 'Sorry, I could not finish that.', 'booking' => $booking]);
    }

    // The only thing the model is allowed to call.
    private function tools(): array
    {
        return [[
            'type' => 'function',
            'function' => [
                'name' => 'create_booking',
                'description' => 'Create the booking for the trip the user just confirmed. Call ONLY after you proposed the trip with prices and the user explicitly said to book it. Never state prices yourself after booking; the system returns the real total.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array', 'minItems' => 1, 'maxItems' => 12,
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'listing_id' => ['type' => 'string', 'description' => 'id from the live catalog'],
                                    'date' => ['type' => 'string', 'description' => 'start date YYYY-MM-DD'],
                                    'nights' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'description' => 'nights, only for per_night items, else 1'],
                                    'guests' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                                ],
                                'required' => ['listing_id', 'date', 'guests'],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            ],
        ]];
    }

    // Builds the trip, then hands it to the same checkout the website uses, so the money path is
    // identical to a booking made by hand.
    private function createBooking(?User $user, array $rows, array $args, string $lastUserText): array
    {
        if (! $user) {
            return ['error' => 'not_signed_in: ask the user to sign in first'];
        }
        if (! preg_match(self::CONFIRM, $lastUserText)) {
            return ['error' => 'not_confirmed: ask the user to confirm explicitly first'];
        }

        $items = array_slice(is_array($args['items'] ?? null) ? $args['items'] : [], 0, 12);
        if (! $items) {
            return ['error' => 'no items'];
        }

        $known = array_column($rows, 'id');
        $today = now()->toDateString();

        foreach ($items as $it) {
            if (! in_array($it['listing_id'] ?? '', $known, true)) {
                return ['error' => 'unknown listing id '.($it['listing_id'] ?? '')];
            }
            $date = (string) ($it['date'] ?? '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $today) {
                return ['error' => 'invalid or past date for '.$it['listing_id']];
            }
        }

        $tripId = (string) Str::uuid();
        DB::table('trips')->insert([
            'id' => $tripId,
            'user_id' => $user->id,
            'title' => 'Chat trip',
            'status' => 'draft',
            'created_at' => now(),
        ]);

        foreach ($items as $it) {
            DB::table('trip_items')->insert([
                'trip_id' => $tripId,
                'listing_id' => $it['listing_id'],
                'day' => $it['date'],
                'nights' => min(max((int) ($it['nights'] ?? 1), 1), 30),
                'guests' => min(max((int) ($it['guests'] ?? 1), 1), 20),
            ]);
        }

        try {
            $orderId = app(BookingService::class)->checkout($user, $tripId, 'USD');
        } catch (\Throwable $e) {
            DB::table('trip_items')->where('trip_id', $tripId)->delete();
            DB::table('trips')->where('id', $tripId)->delete();

            return ['error' => $e->getMessage()];
        }

        $order = DB::table('orders')->where('id', $orderId)->first(['invoice_no', 'total_usd', 'currency']);

        return [
            'order_id' => $orderId,
            'invoice_no' => $order?->invoice_no,
            'total_usd' => $order?->total_usd,
            'status' => 'booked_awaiting_payment',
        ];
    }

    // ---------------------------------------------------------------- chat translator
    //
    // POST /api/ai/translate { message_id, lang, kind } with the reader's token. The message is read
    // through the same access rules as the chat itself, so only a party of that booking can ask.
    public function translate(Request $request): JsonResponse
    {
        $names = [
            'ar' => 'Arabic (use natural Egyptian-friendly Modern Standard Arabic; keep it simple)', 'en' => 'English',
            'fr' => 'French', 'de' => 'German', 'es' => 'Spanish', 'it' => 'Italian', 'ru' => 'Russian',
            'zh' => 'Chinese (Simplified)', 'ja' => 'Japanese', 'ko' => 'Korean', 'tr' => 'Turkish',
            'pt' => 'Portuguese', 'nl' => 'Dutch', 'pl' => 'Polish', 'hi' => 'Hindi', 'uk' => 'Ukrainian',
            'sv' => 'Swedish', 'el' => 'Greek', 'he' => 'Hebrew', 'fa' => 'Persian', 'id' => 'Indonesian',
            'cs' => 'Czech', 'ro' => 'Romanian',
        ];

        $id = (string) $request->input('message_id', '');
        $lang = strtolower(explode('-', (string) $request->input('lang', ''))[0]);
        $support = $request->input('kind') === 'support';

        if (! preg_match('/^[0-9a-f-]{36}$/i', $id) || ! isset($names[$lang])) {
            return response()->json(['error' => 'bad request'], 400);
        }

        $table = $support ? 'support_messages' : 'messages';
        $cache = $support ? 'support_translations' : 'message_translations';

        // Read the message through the same access rules the chat itself uses, so only a party of
        // that booking (or the owner of a support ticket) can ask for a translation.
        $q = DB::table($table)->where('id', $id);
        \App\Support\Access::scopeRead($table, $q, $request->user());
        $msg = $q->first(['id', 'body']);
        if (! $msg) {
            return response()->json(['error' => 'not found'], 404);
        }

        $cached = DB::table($cache)->where('message_id', $id)->where('lang', $lang)->value('body');
        if ($cached) {
            return response()->json(['text' => $cached, 'cached' => true]);
        }

        $key = config('services.groq.key');
        if (! $key) {
            return response()->json(['error' => 'translation not configured'], 503);
        }

        $system = 'You translate chat messages between a tourist or partner and a service provider or the Kemet support team in Egypt. '
            .'Translate the user\'s message into '.$names[$lang].'. Translate the meaning the way a native speaker would say it in everyday speech '
            .'(for example "pick me up" means to collect someone by car, never a literal verb). For Arabic use simple, friendly wording that Egyptians understand. '
            .'Keep names, numbers, times, places and emojis as they are. Do not answer the message, do not add notes. If it is already in the target language, return it unchanged. '
            .'Reply with JSON only: {"src":"<ISO 639-1 code of the original language>","text":"<translation>"}';

        $res = Http::withToken($key)->timeout(30)->post('https://api.groq.com/openai/v1/chat/completions', [
            'model' => self::CHAT_MODEL,
            'temperature' => 0,
            'max_tokens' => 900,
            'reasoning_effort' => 'low',
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => (string) $msg->body],
            ],
        ]);

        if ($res->status() === 429) {
            return response()->json(['error' => 'busy'], 429);
        }
        if (! $res->successful()) {
            return response()->json(['error' => 'model error', 'status' => $res->status()], 502);
        }

        $out = json_decode((string) ($res->json('choices.0.message.content') ?? ''), true) ?: [];
        $text = trim(mb_substr((string) ($out['text'] ?? ''), 0, 4000));
        if ($text === '') {
            return response()->json(['error' => 'empty'], 502);
        }

        DB::table($cache)->insertOrIgnore(['message_id' => $id, 'lang' => $lang, 'body' => $text]);

        $src = strtolower(substr((string) ($out['src'] ?? ''), 0, 5));
        if (preg_match('/^[a-z]{2,3}$/', $src)) {
            DB::table($table)->where('id', $id)->whereNull('src_lang')->update(['src_lang' => $src]);
        }

        return response()->json(['text' => $text, 'src' => $src]);
    }

    // ---------------------------------------------------------------- voice token
    //
    // POST /api/ai/voice-token: a short-lived LiveKit token so the browser can join a voice room.
    // HS256 is signed here with hash_hmac; no library needed.
    public function voiceToken(): JsonResponse
    {
        $url = (string) config('services.livekit.url');
        $key = (string) config('services.livekit.key');
        $secret = (string) config('services.livekit.secret');

        if ($url === '' || $key === '' || $secret === '') {
            return response()->json(['error' => 'voice is not configured'], 503);
        }

        $room = 'kemet-'.substr((string) Str::uuid(), 0, 12);
        $identity = 'guest-'.substr((string) Str::uuid(), 0, 8);
        $now = time();

        $b64 = function (string $raw): string {
            return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        };

        $head = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64(json_encode([
            'iss' => $key,
            'sub' => $identity,
            'nbf' => $now - 5,
            'exp' => $now + 900,
            'name' => 'Guest',
            'video' => ['room' => $room, 'roomJoin' => true, 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => true],
            'roomConfig' => ['agents' => [['agentName' => config('services.livekit.agent') ?: 'assistant-19f8']]],
        ]));

        $sig = $b64(hash_hmac('sha256', $head.'.'.$body, $secret, true));

        return response()->json(['url' => $url, 'token' => $head.'.'.$body.'.'.$sig, 'room' => $room]);
    }

    // ---------------------------------------------------------------- helpers

    private function groq(array $body): array
    {
        $key = (string) config('services.groq.key');
        if ($key === '') {
            return [];
        }

        $res = Http::withToken($key)->timeout(60)->post('https://api.groq.com/openai/v1/chat/completions', $body);

        return $res->successful() ? (array) $res->json() : [];
    }

    private function attr($attributes): array
    {
        if (is_string($attributes)) {
            return json_decode($attributes, true) ?: [];
        }

        return (array) ($attributes ?? []);
    }
}
