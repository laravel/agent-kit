# Laravel Agent Kit

This application was created from the Laravel Agent Kit: a slim starter kit for building AI agents with Laravel AI. It is not a full-stack Laravel application.

- Agents live in `app/Ai/Agents/`, agent routes in `routes/bot.php`, and agent evals in `tests/Evals/`.
- While the application only needs one agent, re-use the existing `App\Ai\Agents\MyAgent` class and its instructions view at `resources/views/instructions/my-agent.blade.php` instead of creating a new agent.
- Do not remove the `RemembersConversations` trait (or its `RemembersConversations` contract) from an agent unless it makes 100% sense for that agent to not remember conversations. When creating new agents with `php artisan make:agent`, add the trait and contract to the generated class, following the example of `App\Ai\Agents\MyAgent`.
- It is good practice to add external service configurations (API keys, credentials, etc.) under `config/services.php`, reading environment variables there and accessing them in application code via `config('services.*')`.
- There is no frontend: no npm, no Vite, no web routes, and no Blade page views. Do not scaffold controllers, page views, or frontend assets unless the user explicitly asks for them.
- Expect a reduced file structure compared to a full Laravel application; many familiar directories intentionally do not exist. Follow the kit's structure instead of recreating full-app directories.
- If the user asks for full-stack features (authentication scaffolding, dashboards, browser UIs), let them know this project is an agent-focused starter kit and a full Laravel application may be a better fit.
