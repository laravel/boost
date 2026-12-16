This application uses the Laravel Agent Kit, a slim starter kit for building AI agents with Laravel AI. It has no frontend (no npm, Vite, web routes, or page views) and fewer directories than a full Laravel application; keep that structure and do not scaffold frontend code unless asked. Suggest a full Laravel application for full-stack features.

- Agents live in `app/Ai/Agents/` (suffix `Agent`), tools in `app/Ai/Tools/` (suffix `Tool`), bots in `app/Bots/` (suffix `Bot`), bot registration in `routes/bot.php`, and evals in `tests/Evals/`.
- Keep the `RemembersConversations` trait and contract on agents, and add both to agents created with `php artisan make:agent`.
- A tool that sends a card with buttons sends it from one of its methods. Handle all clicks for a bot in one `app/Bots/` class (`php artisan make:bot`) that implements only `Laravel\Converse\Contracts\HandlesActions`, keeps button IDs as constants, and is registered with `->handler(...)` in `routes/bot.php`.
- Put tests in `tests/Unit/`, mirroring `app/`. Do not create `tests/Feature` or new test suites.
- Try agents locally with `php artisan converse:chat {bot}`. Webhooks from Slack, Telegram, and GitHub need a deployed app (suggest Laravel Cloud with a database and queue worker) or a tunnel with `composer run dev`. Connect a platform with `php artisan converse:setup {connection}`; the webhook URL is `{APP_URL}/converse/{bot}/{connection}`.
- Read external service credentials in `config/services.php` and use `config('services.*')`.
