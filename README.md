# RehoSpace Hub (rehospace.com)

The RehoSpace company website, now a Laravel 12 app. It serves the original bilingual pages (English at `/`, Kiswahili at `/sw/`) unchanged, and adds:

- a blog and a share page for every post (`/blog`, `/sw/blog`, `/p/{code}`);
- click tracking for campaign links (`/go/{code}`);
- public downloads of the offline apps, with a download code that links each download to the app's registration;
- leads and events from the licence servers (`POST /api/leads/install`);
- the owner's admin, including the auto-poster.

Every module starts switched off. The owner switches each on in the admin.

## Layout

```
resources/site/pages/<lang>/<page>.html   original page bodies: edit content here
resources/site/partials/<lang>/            head (meta, structured data, topbar, navbar) and footer
resources/site/partials/mountains.svg
config/site.php                            page titles and meta descriptions, one entry per page and language
app/Support/SitePage.php                   puts head + body + footer together, as the old build.sh did
resources/views/hub/                       Blade bodies of the new pages (blog, share, downloads), wrapped in the same head and footer
public/css, public/js, public/img, public/video   site assets (unchanged)
public/css/hub.css, public/js/hub.js       styles and scripts for the new pages
```

Placeholders in the partials and bodies (`{{TITLE}}`, `{{BASE}}`, `{{CSS_V}}`, `{{MOUNTAINS}}`, ...) work as before. `{{CSS_V}}` and `{{JS_V}}` are the first 8 hex digits of the file's md5, so a changed `style.css` or `main.js` gets a new URL at once. In Blade views write `@{{MOUNTAINS}}`.

Keep both languages in sync: every English page has a Kiswahili twin with the same file name.

## Develop

```
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan serve
php artisan test
```

## Images

`npm run images` turns the source JPG/PNG files in `public/img/` into WebP versions, the 1200x630 share image and the favicons (uses sharp).
