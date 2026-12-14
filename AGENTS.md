# Local development

- Use the PHP 8.3+ CLI available on PATH. The local XAMPP Apache currently runs PHP 8.2 and cannot serve this Laravel application directly.
- Local application URL: http://localhost:8000. MySQL database: `vox_tech_global`. Never commit `.env` or credentials.
- Run `php artisan test`; PHPUnit uses SQLite `:memory:` independently of the local MySQL database.
- Import verified editorial content with `php artisan db:seed --class=EditorialSeeder`. This import preserves existing entries and editorial modifications. Do not use the default `DatabaseSeeder` for the real site: it inserts demo accounts, articles, subscribers and campaigns with shifted dates.
- Editorial articles and source references live in `database/data/editorial.json`. Keep real dates and distinguish company announcements from independently verified outcomes.
- Sourced news lots: `php artisan db:seed --class=NewsBatchSeeder` (`news-batch-2026-11-26.json`) and `--class=NewsExpansionSeeder` (`news-expansion-{rubrique}.json`, exactly 48 per rubrique). Imports skip existing slugs, require source dates ≥ 2026-01-01 and publish at the real source date.
- Ads (Admin → Publicités): several campaigns can run per slot; each slot has a configurable timed carousel (`rotation_seconds`, `rotation_order`, `max_ads`). Creatives: image (converted to WebP, JPEG for the newsletter slot) or animated GIF (kept as-is), checked against slot proportions ±20 %. Display requires the `ads_on` setting.
- Mail theme is `vox-theme` (`resources/views/vendor/mail/html/themes/vox-theme.css`). Do not name a theme like a view in `resources/views/mail/` (Laravel would use that view as CSS). Transactional mails are queued (`QUEUE_CONNECTION=database`): they only leave when cron runs `schedule:run` (or a worker runs).
- Create the initial administrator interactively with `php artisan vox:admin`. Never use the documented demo password for a real account.
- Production domain/HTTPS, cron and legal publisher/hosting details require owner-supplied configuration. Never run the queue worker or send a real newsletter without explicit approval.
- Import licensed photographs with `php artisan db:seed --class=EditorialImageSeeder`. The image manifest is `database/data/editorial-images.json`; existing covers and custom SEO titles are preserved. Photos are stored locally as WebP with 480/960 px variants. Credit, source, license, caption and alt text can be edited in Admin → Médiathèque.
