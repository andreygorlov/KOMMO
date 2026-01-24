=== Kommo Senzey Search ===
Contributors: yourname
Tags: kommo, senzey, search, client
Requires at least: 5.0
Tested up to: 6.4
Stable tag: 1.2.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search for clients in Senzey by phone number

== Description ==

תוסף WordPress שמאפשר חיפוש לקוחות במערכות Senzey ו-Kommo לפי מספר טלפון, והוספת לידים חדשים ל-Kommo. התוסף מציג את כל פרטי הלקוח שנמצאו ומאפשר גישה ישירה לפרופיל הלקוח ולהצעות המחיר שלו.

== Installation ==

1. העלה את התיקייה `kommo-senzey-search` לתיקיית `/wp-content/plugins/` של WordPress
2. הפעל את התוסף דרך תפריט 'תוספים' ב-WordPress
3. הוסף את ה-shortcode `[kommo_senzey_search]` לעמוד או לפוסט שבו תרצה להציג את טופס החיפוש

== Configuration ==

להגדרת התוסף, עבור ל: **הגדרות > Kommo Senzey Search** בתפריט הניהול של WordPress.

שם תוכל להגדיר:
- שם חשבון Senzey
- שם משתמש Senzey
- סיסמת Senzey
- Subdomain של Kommo
- Token של Kommo

== Usage ==

התוסף מספק 2 shortcodes שונים:

1. טופס מלא עם כל הלשוניות:
[kommo_senzey_search]

או עם כותרת מותאמת:
[kommo_senzey_search title="חיפוש לקוח"]

2. הוספת ליד ל-Kommo בלבד:
[kommo_add_lead]

או עם כותרת מותאמת:
[kommo_add_lead title="הוסף ליד חדש"]

== Changelog ==

= 1.2.0 =
* הוספת shortcode נפרד להוספת לידים: [kommo_add_lead]
* אפשרות להשתמש בכל shortcode בעמוד נפרד

= 1.1.0 =
* הוספת חיפוש ב-Kommo לפי מספר טלפון
* הוספת ממשק להוספת לידים חדשים ל-Kommo
* הוספת ממשק עם לשוניות (tabs) - Senzey, Kommo Search, Kommo Add
* הוספת הגדרות Kommo (Subdomain ו-Token) בעמוד ההגדרות

= 1.0.3 =
* שיפורי אבטחה: הפעלת SSL verification
* שיפור: טעינת scripts רק כש-shortcode קיים בעמוד
* שיפור: עדכון סיסמה רק אם הוזנה חדשה
* הוספת Requires at least ו-Requires PHP ב-header

= 1.0.2 =
* הוספת עמוד הגדרות בתפריט הניהול
* אפשרות לשנות הגדרות Senzey דרך ממשק הניהול

= 1.0.1 =
* תיקון מבנה ZIP להתקנה

= 1.0.0 =
* שחרור ראשוני
