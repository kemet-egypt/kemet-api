# Applies the cutover wording in tools/PRIVACY-CUTOVER.md to the site's privacy page.
# Run it only when the live site is being moved to Neon + our own API.
import sys
P = "/downloads/kemet/privacy.html"
PAIRS = [
 ("Supabase (database, sign-in, file storage), Render (website hosting), Paymob (payments)",
  "Neon (database), Render (website hosting and our own API), Paymob (payments)"),
 ("Supabase (قاعدة البيانات وتسجيل الدخول وتخزين الملفات)، وRender (استضافة الموقع)",
  "Neon (قاعدة البيانات)، وRender (استضافة الموقع والـ API الخاص بنا)"),
]
s = open(P, encoding="utf-8").read()
for old, new in PAIRS:
    if old not in s:
        print("NOT FOUND, nothing changed:", old[:60]); sys.exit(1)
for old, new in PAIRS:
    s = s.replace(old, new)
open(P, "w", encoding="utf-8").write(s)
print("privacy page updated")
