<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminService;
use App\Services\BookingService;
use App\Services\ChatService;
use App\Services\MoneyService;
use App\Services\SharingService;
use App\Services\SupportService;
use App\Services\ListingService;
use Illuminate\Http\Request;

// The old site called database functions by name, for example sb.rpc("search_listings", {...}).
// The same names now point at PHP methods. The list below is the whole surface: anything
// not named here does not exist as far as the internet is concerned.
class RpcController extends Controller
{
    private array $map = [
        'search_listings' => [ListingService::class, 'search', ['p_q', 'p_limit']],
        'eff_price' => [ListingService::class, 'effectivePrice', ['p_listing', 'p_day', 'p_base']],
        'listing_social' => [ListingService::class, 'social', ['p_listing']],
        'listing_reviews' => [ListingService::class, 'reviews', ['p_listing']],
        'partner_reviews' => [ListingService::class, 'partnerReviews', ['p_partner']],
        'partner_rating' => [ListingService::class, 'partnerRating', ['p_partner']],
        'track_listing_view' => [ListingService::class, 'trackView', ['p_listing']],
        'set_buffer' => [ListingService::class, 'setBuffer', ['p_listing', 'p_hours'], true],
        'reply_review' => [ListingService::class, 'replyReview', ['p_review', 'p_text'], true],

        'checkout_trip' => [BookingService::class, 'checkout', ['p_trip', 'p_currency'], true],
        'cancel_order' => [BookingService::class, 'cancelOrder', ['p_order'], true],
        'order_pay_state' => [BookingService::class, 'payState', ['p_order'], true],
        'partner_respond' => [BookingService::class, 'partnerRespond', ['p_booking', 'p_action', 'p_reason'], true],
        'set_pickup' => [BookingService::class, 'setPickup', ['p_booking', 'p_pickup', 'p_dropoff', 'p_time', 'p_phone'], true],
        'set_trip_stage' => [BookingService::class, 'setStage', ['p_booking', 'p_stage'], true],
        'my_pickup_code' => [BookingService::class, 'pickupCode', ['p_booking'], true],
        'verify_pickup_code' => [BookingService::class, 'verifyCode', ['p_booking', 'p_code'], true],
        'request_reschedule' => [BookingService::class, 'requestReschedule', ['p_booking', 'p_start'], true],
        'respond_reschedule' => [BookingService::class, 'respondReschedule', ['p_request', 'p_accept', 'p_reason'], true],

        'chat_unread' => [ChatService::class, 'unread', [], true],
        'mark_chat_read' => [ChatService::class, 'markRead', ['b'], true],
        'touch_seen' => [ChatService::class, 'touchSeen', [], true],

        'my_balance' => [MoneyService::class, 'balance', [], true],
        'my_partner_payouts' => [MoneyService::class, 'payouts', [], true],
        'my_price_lock' => [MoneyService::class, 'priceLock', [], true],
        'request_withdrawal' => [MoneyService::class, 'requestWithdrawal', ['p_amount', 'p_method', 'p_name', 'p_number', 'p_bank'], true],

        'support_unread' => [SupportService::class, 'unread', [], true],
        'support_list' => [SupportService::class, 'list', ['p_status'], true],
        'support_open_ticket' => [SupportService::class, 'openTicket', ['p_subject', 'p_category', 'p_booking', 'p_body', 'p_user'], true],
        'support_send' => [SupportService::class, 'send', ['p_ticket', 'p_body', 'p_path', 'p_name', 'p_type', 'p_internal'], true],
        'support_mark_read' => [SupportService::class, 'markRead', ['p_ticket'], true],
        'support_rate' => [SupportService::class, 'rate', ['p_ticket', 'p_score', 'p_note'], true],
        'support_my_bookings' => [SupportService::class, 'myBookings', [], true],
        'support_set_status' => [SupportService::class, 'setStatus', ['p_ticket', 'p_status'], true],

        'share_location' => [SharingService::class, 'shareLocation', ['b', 'p_lat', 'p_lng', 'p_acc', 'p_speed', 'p_head'], true],
        'stop_sharing' => [SharingService::class, 'stopSharing', ['b'], true],
        'create_trip_share' => [SharingService::class, 'createTripShare', ['p_booking', 'p_location'], true],
        'shared_trip' => [SharingService::class, 'sharedTrip', ['p_token']],
        'stop_trip_share' => [SharingService::class, 'stopTripShare', ['p_booking'], true],

        'request_refund' => [MoneyService::class, 'requestRefund', ['p_order'], true],

        'admin_stats' => [AdminService::class, 'stats', ['p_days'], true],
        'admin_growth' => [AdminService::class, 'growth', ['p_days'], true],
        'admin_report' => [AdminService::class, 'report', ['p_from', 'p_to'], true],
        'admin_find_users' => [AdminService::class, 'findUsers', ['q'], true],
        'admin_pending_users' => [AdminService::class, 'pendingUsers', [], true],
        'admin_issue_signup_code' => [AdminService::class, 'issueSignupCode', ['p_user'], true],
        'admin_set_order' => [AdminService::class, 'setOrder', ['p_order', 'p_status', 'p_ref'], true],
        'admin_process_refund' => [AdminService::class, 'processRefund', ['p_req', 'p_approve', 'p_note'], true],
        'admin_process_withdrawal' => [AdminService::class, 'processWithdrawal', ['p_id', 'p_action', 'p_note'], true],
        'admin_withdrawals' => [AdminService::class, 'withdrawals', [], true],
        'admin_reviews' => [AdminService::class, 'reviews', [], true],
        'admin_moderate_review' => [AdminService::class, 'moderateReview', ['p_review', 'p_hide', 'p_reason'], true],
        'admin_set_min_withdrawal' => [AdminService::class, 'setMinWithdrawal', ['p_min'], true],
        'admin_set_pay_hours' => [AdminService::class, 'setPayHours', ['p_hours'], true],
        'admin_set_response_hours' => [AdminService::class, 'setResponseHours', ['p_hours'], true],
        'admin_decide_dispute' => [AdminService::class, 'decideDispute', ['p_ticket', 'p_pct', 'p_note'], true],
    ];

    public function __invoke(Request $request, string $name)
    {
        if (! isset($this->map[$name])) {
            return response()->json(['message' => "Unknown function: $name"], 404);
        }

        [$class, $method, $params] = $this->map[$name];
        $needsUser = $this->map[$name][3] ?? false;
        if ($needsUser && ! $request->user()) {
            return response()->json(['message' => 'Please sign in'], 401);
        }

        $args = [];
        foreach ($params as $p) {
            $args[] = $request->input($p);
        }
        if ($needsUser) {
            array_unshift($args, $request->user());
        }

        $result = app($class)->$method(...$args);

        return response()->json($result);
    }
}
