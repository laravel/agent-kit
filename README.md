<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/dt/laravel/agent-kit" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/v/laravel/agent-kit" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/l/laravel/agent-kit" alt="License"></a>
</p>

## Introduction

Agent Kit is a slim Laravel application for building AI agents that live where your team already talks. It ships with [Laravel AI](https://github.com/laravel/ai) for the agent itself and [Laravel Converse](https://github.com/laravel/converse) for the chat platforms the agent talks on, so you write the agent and its tools while the kit handles conversation memory, webhooks, and queued work.

There is no frontend, no authentication scaffolding, and no web routes — only the pieces an agent needs. Agents live in `app/Ai/Agents`, their tools in `app/Ai/Tools`, and the bots that expose them to Slack and Telegram in `routes/bot.php`.

## Getting Started

Create a new agent application via Composer:

```bash
composer create-project laravel/agent-kit my-agent --repository='{"type":"vcs","url":"https://github.com/laravel/agent-kit"}' --stability=dev
```

Once the application has been created, prepare its environment file, application key, and SQLite database:

```bash
cd my-agent
composer setup
```

Finally, give your agent a model to think with. Agent Kit uses OpenAI by default, so place your key in the `OPENAI_API_KEY` environment variable:

```ini
OPENAI_API_KEY=sk-your-key
```

Of course, you may use any provider Laravel AI supports. To use Anthropic instead, set `ANTHROPIC_API_KEY` in your environment file and change the `default` option of your `config/ai.php` configuration file to `anthropic`.

## Building Your First Agent

The rest of this guide builds a small agent that answers weather questions in Slack. It takes four steps: write the agent, give it a tool, register it as a bot, and put it in front of Slack.

### Writing the Agent

A fresh application already contains an agent at `app/Ai/Agents/Assistant.php`, and that is the one this guide builds on. It is a small class describing what the agent knows and what it can do:

```php
namespace App\Ai\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Stringable;

class Assistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return 'You are a helpful assistant.';
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return [
            //
        ];
    }
}
```

The `RemembersConversations` trait, paired with the `Conversational` contract, gives the agent a durable memory. Keep both on any agent that talks in a chat window: without them the agent answers each message as though it were the first thing anyone had ever said to it.

The default instructions are a plain string. Instructions may also be a Blade view, which lets you pull live application data into them. Return `view('instructions.assistant')` from the `instructions` method and write the view in `resources/views/instructions/assistant.blade.php`:

```blade
You are a weather assistant for a team spread across many cities.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two — you are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

### Giving the Agent a Tool

Instructions tell an agent how to behave; tools let it act. Without one, the agent above can only guess at the weather from whatever its model happened to memorize. To create a tool, run the `make:tool` Artisan command:

```bash
php artisan make:tool GetWeather
```

A tool describes itself to the model, declares the arguments it accepts, and does the work. This one reads live conditions from [Open-Meteo](https://open-meteo.com), which is free and needs no API key — one request turns a city name into coordinates, a second turns those coordinates into a reading:

```php
namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetWeather implements Tool
{
    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return 'Get the current weather in a city.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): Stringable|string
    {
        $city = $request->string('city')->trim()->toString();

        $place = Http::get('https://geocoding-api.open-meteo.com/v1/search', [
            'name' => $city,
            'count' => 1,
        ])->json('results.0');

        if ($place === null) {
            return "No city named [{$city}] could be found. Ask the user to confirm the spelling.";
        }

        $current = Http::get('https://api.open-meteo.com/v1/forecast', [
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'current' => 'temperature_2m,wind_speed_10m',
        ])->json('current');

        return "{$place['name']}, {$place['country']}: {$current['temperature_2m']}°C, wind {$current['wind_speed_10m']} km/h.";
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'city' => $schema->string()
                ->description('The city to look up, such as "Lisbon" or "Austin, Texas".')
                ->required(),
        ];
    }
}
```

The description and the argument descriptions are the only things the model reads before deciding to call your tool, so write them the way you would brief a new teammate. Notice that a failed lookup returns an explanation rather than throwing — the model reads that sentence and can tell the user what went wrong.

Then, return the tool from your agent's `tools` method:

```php
use App\Ai\Tools\GetWeather;

public function tools(): iterable
{
    return [
        new GetWeather,
    ];
}
```

The model calls a tool by its class name, so the agent's instructions may now insist on it. In full, `resources/views/instructions/assistant.blade.php` now reads:

```blade
You are a weather assistant for a team spread across many cities.

Call the `GetWeather` tool before answering any question about the weather.
It is your only source, so never answer from memory.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two — you are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

You may add a `name` method to a tool to have the model call it something else.

### Registering the Bot

An agent becomes a chat bot in your application's `routes/bot.php` file. Give it a name, the agent class, and the connections it listens on:

```php
use App\Ai\Agents\Assistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('weather', Assistant::class)
    ->connection('slack');
```

The bot's name determines its webhook URL, so the bot above receives Slack's events at `/converse/weather/slack`. The agent replies to mentions and direct messages, and automatically follows any thread it is mentioned in, so follow-up messages need no second mention.

### Talking to the Agent

Finally, try the agent before it ever reaches Slack by talking to it in your terminal:

```bash
php artisan converse:chat weather
```

Whatever you type reaches the agent as a direct message, and its answer is printed as it arrives, along with the name of each tool it runs along the way:

```text
 You:
 > Do I need a jacket in Lisbon?

  weather
  It is 18°C and clearing in Lisbon, so a light jacket is plenty.
```

Type `exit` to leave. Nothing needs to be running for this: no queue worker, no tunnel, and no Slack application.

### Running the Agent

Start your application's development server, queue worker, and log viewer using the `dev` Composer script:

```bash
composer dev
```

The queue worker is not optional. Converse acknowledges Slack's webhook immediately and performs the agent's turn on the queue, so a bot with no worker running will appear to ignore every message.

### Exposing Your Application

Slack delivers its events over the public internet and verifies your webhook URL by calling it the moment the application is created, so your agent must already be running behind a public HTTPS URL before you visit api.slack.com. A `localhost` address or a Herd `.test` domain will not do — Slack's servers cannot reach either one.

[Expose](https://expose.dev) tunnels a public URL to your local development server. It ships with [Laravel Herd](https://herd.laravel.com), and may otherwise be installed globally via Composer:

```bash
composer global require exposedev/expose
expose token your-expose-token
expose share http://localhost:8000 --subdomain=weather-agent
```

Your token is shown on your Expose dashboard the first time you sign in. Leave the tunnel running alongside `composer dev`.

The `--subdomain` option decides the host your bot answers on. Expose prints the public URL when the tunnel starts, and it includes the region it connected you to — something like `https://weather-agent.eu-1.sharedwithexpose.com`. Always copy the URL Expose prints rather than assuming the host, then append the bot's webhook path:

```text
https://weather-agent.eu-1.sharedwithexpose.com/converse/weather/slack
```

Subdomains are first come, first served across everyone sharing through Expose, so choose something specific to you — if the name is already in use, Expose reports an error and closes the connection. Choosing your own subdomain requires Expose Pro or your own Expose server. Without it, Expose invents a fresh subdomain such as `a1b2c3.eu-1.sharedwithexpose.com` on every run, which works just as well, but each restart means updating the request URL in your Slack application's settings and letting Slack verify it again.

[ngrok](https://ngrok.com) does the same job with `ngrok http 8000`, as does any other tunnel you prefer.

### Connecting to Slack

Converse receives Slack events through a Slack application you create in your own workspace. The fastest way to create one is from an application manifest, which fills in every scope and event your agent needs.

Head to [api.slack.com/apps](https://api.slack.com/apps), click **Create New App**, choose **From a manifest**, and select the workspace the bot should live in. Then, paste the YAML manifest below, replacing every `weather` with your bot's name and the `request_url` host with your own tunnel's:

```yaml
display_information:
  name: weather
features:
  bot_user:
    display_name: weather
    always_online: true
  slash_commands:
    - command: /weather
      url: https://weather-agent.eu-1.sharedwithexpose.com/converse/weather/slack
      description: Converse feature demos
      usage_hint: help
      should_escape: false
oauth_config:
  scopes:
    bot:
      - app_mentions:read
      - assistant:write
      - channels:history
      - channels:read
      - chat:write
      - chat:write.public
      - commands
      - files:read
      - files:write
      - groups:history
      - groups:read
      - im:history
      - im:read
      - im:write
      - mpim:history
      - mpim:read
      - reactions:read
      - reactions:write
      - users:read
  pkce_enabled: false
settings:
  event_subscriptions:
    request_url: https://weather-agent.eu-1.sharedwithexpose.com/converse/weather/slack
    bot_events:
      - app_mention
      - message.channels
      - message.groups
      - message.im
      - message.mpim
      - reaction_added
      - reaction_removed
  interactivity:
    is_enabled: true
    request_url: https://weather-agent.eu-1.sharedwithexpose.com/converse/weather/slack
  org_deploy_enabled: false
  socket_mode_enabled: false
  token_rotation_enabled: false
  is_mcp_enabled: false
```

All three request URLs are the same: Converse serves events, button clicks, and slash commands from the single `/converse/{bot}/{connection}` route. Interactivity is what carries button clicks back to your agent — without it, the approval cards Converse posts before a sensitive tool runs have buttons that do nothing.

Slack creates the application right away, but leaves the request URL unverified and shows a warning above the manifest reading `settings.event_subscriptions.request_url` URL isn't verified. That is expected: Slack signs its verification request, and Converse rejects every unsigned or mismatched request — including that one — until your application knows the signing secret. Leave the warning alone for now and collect the two credentials first.

From your Slack application's **Install App** page, install the application into your workspace and copy the "Bot User OAuth Token" — it begins with `xoxb-` — into the `SLACK_BOT_TOKEN` environment variable. Then, from the **Basic Information** page, copy the "Signing Secret" into the `SLACK_WEBHOOK_SECRET` environment variable:

```ini
SLACK_BOT_TOKEN=xoxb-your-bot-token
SLACK_WEBHOOK_SECRET=your-signing-secret
```

Restart `composer dev` so your application picks up the new environment values, and make sure your tunnel is still running. Then return to the **App Manifest** page and press **Click here to verify** in that warning. Slack calls your webhook, Converse answers the challenge, and the warning disappears. If it does not, the usual causes are a stale `composer dev` that has not read the new secret, a tunnel that has restarted onto a different subdomain, or a bot name in the URL that does not match the one registered in `routes/bot.php`.

Finally, invite the bot to the channels it should listen to by sending `/invite @weather` in each one. The bot receives direct messages without an invitation.

Now mention the bot in a channel it belongs to. It shows a typing indicator — naming each tool as it runs — and then replies in the thread.

The manifest above already carries the scopes and events behind every Converse feature — slash commands, emoji reactions, file uploads, and group and multi-person conversations. The [Converse documentation](https://github.com/laravel/converse) covers each of them, as well as Telegram, which your agent may also listen on by adding `->connection('slack', 'telegram')` to its registration.

### Testing the Agent

Tests live in `tests/Unit`, mirroring the structure of your `app` directory. Evals — tests that grade the agent's actual answers — live in `tests/Evals`:

```php
use App\Ai\Agents\Assistant;

it('reports the weather for a city', function () {
    expect(Assistant::class)
        ->prompt('Do I need a jacket in Lisbon?')
        ->toBeCorrect(expected: 'A current temperature for Lisbon');
});
```

Run the whole suite using the `test` Composer script:

```bash
composer test
```

Evals call your AI provider, so they need an API key and cost money on each run.

## Going Further

The agent you just built uses a thin slice of each package underneath it. When you are ready to go deeper, there are two places to read.

The [Laravel AI SDK documentation](https://laravel.com/docs/ai-sdk) covers everything the agent itself can do: giving an agent structured output instead of prose, pausing a run for human approval before a tool does something consequential, failing over to a second provider when the first one is down, and generating images, speech, transcriptions, and embeddings. Its "Testing" section documents the fakes that let you assert an agent's behavior without calling a provider, and its "Events" section is where you will look when you want to log or meter every invocation.

The [Laravel Converse readme](https://github.com/laravel/converse) covers everything that happens between the agent and the chat window. Beyond the mention-and-reply loop used above, it documents cards — portable, structured messages that render as Block Kit on Slack and as an inline keyboard on Telegram — along with the button clicks they send back, slash commands, emoji reactions, attachments in both directions, ephemeral messages, and the durable thread meta store your bot can remember state in. Its "AI Agents" section is the one to read next: it explains the conversation memory linking each thread to one agent conversation, the thread-aware tools your agent is handed for free, the approval cards Converse posts before a sensitive tool runs, how a message arriving mid-run steers the agent instead of being dropped, and how to give a bot scheduled turns on a cron. It also documents Telegram setup, testing bots with `Converse::fake`, and writing a driver for a platform Converse does not ship with.

## Contributing

Thank you for considering contributing to Agent Kit! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Agent Kit, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

Agent Kit is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
