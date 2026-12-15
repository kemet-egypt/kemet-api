# Privacy policy wording for the cutover (staged, NOT applied)

The live page is correct today: it names Supabase, which is what stores the data now.
It becomes wrong the moment we point kemet-egypt.onrender.com at the Laravel API on Neon,
so this change goes in at that same moment, not before and not after.

File: /downloads/kemet/privacy.html, two lines (English 660, Arabic 667).

Old (English)
"Supabase (database, sign-in, file storage), Render (website hosting), Paymob (payments), Groq (AI chat and image understanding), LiveKit (voice assistant), and an email service for booking messages. They process data only to provide their service."

New (English)
"Neon (database), Render (website hosting and our own API), Paymob (payments), Groq (AI chat and image understanding), LiveKit (voice assistant), and an email service for booking messages. They process data only to provide their service."

Old (Arabic)
"Supabase (قاعدة البيانات وتسجيل الدخول وتخزين الملفات)، وRender (استضافة الموقع)، وPaymob (المدفوعات)، وGroq (الدردشة الذكية وفهم الصور)، وLiveKit (المساعد الصوتي)، وخدمة بريد لرسائل الحجز. يعالجون البيانات فقط لتقديم خدمتهم."

New (Arabic)
"Neon (قاعدة البيانات)، وRender (استضافة الموقع والـ API الخاص بنا)، وPaymob (المدفوعات)، وGroq (الدردشة الذكية وفهم الصور)، وLiveKit (المساعد الصوتي)، وخدمة بريد لرسائل الحجز. يعالجون البيانات فقط لتقديم خدمتهم."

Apply with: python3 tools/apply_privacy_cutover.py  (it refuses if the old text is not found,
so it cannot half-apply). Then rebuild nothing: privacy.html is static, just push and redeploy.
