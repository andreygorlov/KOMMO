# הרצת WordPress ב-Docker לבדיקת התוסף

## התקנה מהירה:

1. **הרץ את Docker Compose:**
   ```bash
   docker-compose up -d
   ```

2. **חכה כמה שניות** עד ש-WordPress יעלה (תוכל לבדוק עם):
   ```bash
   docker-compose logs -f wordpress
   ```

3. **פתח בדפדפן:**
   - גש ל: http://localhost:8080
   - בצע את תהליך ההתקנה של WordPress (בחר שפה, שם משתמש, סיסמה וכו')

4. **התוסף כבר מותקן!**
   - התוסף נמצא ב: `wp-content/plugins/kommo-senzey-search`
   - עבור ל: **תוספים** בתפריט הניהול
   - הפעל את התוסף: **Kommo Senzey Search**

5. **הגדר את התוסף:**
   - עבור ל: **הגדרות > Kommo Senzey Search**
   - הזן את פרטי Senzey ו-Kommo

6. **בדוק את ה-shortcodes:**
   - צור עמוד חדש
   - הוסף: `[kommo_senzey_search]` או `[kommo_add_lead]`
   - שמור וצפה בעמוד

## עצירת Docker:

```bash
docker-compose down
```

## מחיקת כל הנתונים (התחלה מחדש):

```bash
docker-compose down -v
```

## בדיקת לוגים:

```bash
docker-compose logs wordpress
docker-compose logs db
```
