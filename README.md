<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/dt/laravel/agent-kit" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/v/laravel/agent-kit" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/agent-kit"><img src="https://img.shields.io/packagist/l/laravel/agent-kit" alt="License"></a>
</p>

## Introduction

Agent Kit is a Laravel application for building AI agents that talk to your team on Slack and Telegram. It includes [Laravel AI](https://github.com/laravel/ai) for writing the agent and [Laravel Converse](https://github.com/laravel/converse) for connecting it to chat platforms. You write the agent and its tools, and the kit takes care of conversation memory, webhooks, and queued work.

Agent Kit does not include a frontend, authentication scaffolding, or web routes. Agents are stored in `app/Ai/Agents`, tools are stored in `app/Ai/Tools`, and the bots that connect agents to Slack and Telegram are registered in `routes/bot.php`.

## Getting Started

To get started, create a new application using Composer:

```bash
composer create-project laravel/agent-kit my-agent --repository='{"type":"vcs","url":"https://github.com/laravel/agent-kit"}' --stability=dev
```

Once the application has been created, run the `setup` Composer script. This script creates the environment file, the application key, and the SQLite database:

```bash
cd my-agent
composer setup
```

Next, add the API key of your AI provider. Agent Kit uses OpenAI by default, so place your key in the `OPENAI_API_KEY` environment variable:

```ini
OPENAI_API_KEY=sk-your-key
```

You may use any provider that Laravel AI supports. For example, to use Anthropic, set the `ANTHROPIC_API_KEY` environment variable and change the `default` option in your application's `config/ai.php` configuration file to `anthropic`.

## Building Your First Agent

In this guide, we will build an agent that answers questions about the weather in Slack. We will write the agent, give it a tool, register it as a bot, try it in the terminal, and connect it to Slack.

### Writing the Agent

A new application includes an agent at `app/Ai/Agents/Assistant.php`. The agent class defines the instructions the agent follows and the tools it may use:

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

The `RemembersConversations` trait and the `Conversational` contract store the agent's conversation in your database. You should keep both on an agent that talks in a chat. Without them, the agent answers each message without the previous messages of the conversation.

By default, the instructions are a plain string. The `instructions` method may also return a Blade view, which allows you to include application data in the instructions. For example, return `view('instructions.assistant')` from the `instructions` method and create the view at `resources/views/instructions/assistant.blade.php`:

```blade
You are a weather assistant for a team spread across many cities.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two. You are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

### Giving the Agent a Tool

Tools allow an agent to read data and perform actions. Without a tool, the agent can only answer from what its model learned during training, so it does not know the current weather. To create a tool, run the `make:tool` Artisan command:

```bash
php artisan make:tool GetWeatherTool
```

A tool has a description, a schema for the arguments it accepts, and a `handle` method that does the work. The following tool reads the current weather from [Open-Meteo](https://open-meteo.com), which is free and does not require an API key. The first request finds the coordinates of the city, and the second request reads the weather at those coordinates:

```php
namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetWeatherTool implements Tool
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

The model reads the tool's description and the descriptions of its arguments to decide when to call the tool, so you should write them clearly. When the city cannot be found, the tool returns a message instead of throwing an exception. The model reads that message and can tell the user what went wrong.

Next, return the tool from your agent's `tools` method:

```php
use App\Ai\Tools\GetWeatherTool;

public function tools(): iterable
{
    return [
        new GetWeatherTool,
    ];
}
```

The model calls a tool by its class name, so the instructions may refer to the tool by that name. The complete `resources/views/instructions/assistant.blade.php` view now reads:

```blade
You are a weather assistant for a team spread across many cities.

Call the `GetWeatherTool` tool before answering any question about the weather.
It is your only source, so never answer from memory.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two. You are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

If you would like the model to call a tool by a different name, you may add a `name` method to the tool.

### Registering the Bot

Bots are registered in your application's `routes/bot.php` file. A bot is given a name, an agent class, and the connections it listens on:

```php
use App\Ai\Agents\Assistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('weather', Assistant::class)
    ->connection('slack');
```

The bot's name determines its webhook URL, so the bot above receives Slack events at `/converse/weather/slack`. The agent replies to mentions and direct messages. Once the agent is mentioned in a thread, it follows that thread, so follow-up messages do not need another mention.

### Talking to the Agent

Before you connect the agent to Slack, you may talk to it in your terminal using the `converse:chat` Artisan command:

```bash
php artisan converse:chat weather
```

Each message you type reaches the agent as a direct message. The agent's answer is printed as it arrives, along with the name of each tool the agent runs:

```text
 You:
 > Do I need a jacket in Lisbon?

  weather
  It is 18°C and clearing in Lisbon, so a light jacket is plenty.
```

Type `exit` to leave. The `converse:chat` command does not require a queue worker, a deployment, or a Slack application.

### Deploying the Agent

Slack verifies your webhook URL when you create the Slack application, so your agent must be running at a public HTTPS URL first. Deploy the application to [Laravel Cloud](https://cloud.laravel.com) with a database and a queue worker.

Laravel Cloud gives each environment a free `laravel.cloud` domain, or you may attach your own domain. Your webhook URL is that domain followed by the bot's webhook path:

```text
https://weather-agent.laravel.cloud/converse/weather/slack
```

### Connecting to Slack

Converse receives Slack events through a Slack application in your workspace. You may create this application from a manifest, which includes every scope and event your agent needs.

Go to [api.slack.com/apps](https://api.slack.com/apps), click **Create New App**, choose **From a manifest**, and select your workspace. Then, paste the following JSON manifest, replacing each `weather` with your bot's name and `https://weather-agent.laravel.cloud` with your environment's domain:

```json
{
  "display_information": {
    "name": "weather"
  },
  "features": {
    "app_home": {
      "home_tab_enabled": false,
      "messages_tab_enabled": true,
      "messages_tab_read_only_enabled": false
    },
    "bot_user": {
      "display_name": "weather",
      "always_online": true
    },
    "agent_view": {
      "agent_description": "Answers questions about the weather."
    },
    "slash_commands": [
      {
        "command": "/weather",
        "url": "https://weather-agent.laravel.cloud/converse/weather/slack",
        "description": "Talk to the weather bot",
        "usage_hint": "help",
        "should_escape": false
      }
    ]
  },
  "oauth_config": {
    "scopes": {
      "bot": [
        "app_mentions:read",
        "assistant:write",
        "channels:history",
        "channels:read",
        "chat:write",
        "chat:write.public",
        "commands",
        "files:read",
        "files:write",
        "groups:history",
        "groups:read",
        "im:history",
        "im:read",
        "im:write",
        "mpim:history",
        "mpim:read",
        "reactions:read",
        "reactions:write",
        "users:read"
      ]
    },
    "pkce_enabled": false
  },
  "settings": {
    "event_subscriptions": {
      "request_url": "https://weather-agent.laravel.cloud/converse/weather/slack",
      "bot_events": [
        "app_mention",
        "message.channels",
        "message.groups",
        "message.im",
        "message.mpim",
        "reaction_added",
        "reaction_removed"
      ]
    },
    "interactivity": {
      "is_enabled": true,
      "request_url": "https://weather-agent.laravel.cloud/converse/weather/slack"
    },
    "org_deploy_enabled": false,
    "socket_mode_enabled": false,
    "token_rotation_enabled": false,
    "is_mcp_enabled": false
  }
}
```

The three request URLs are the same, because Converse receives events, button clicks, and slash commands on the `/converse/{bot}/{connection}` route. Interactivity sends button clicks to your agent. Without it, the buttons on the approval cards that Converse sends before a sensitive tool runs do nothing.

Slack creates the application and shows the warning "`settings.event_subscriptions.request_url` URL isn't verified". This is expected. Slack signs the verification request, and Converse rejects it until your application has the signing secret. You will verify the URL after you add the credentials.

From your Slack application's **Install App** page, install the application in your workspace and copy the "Bot User OAuth Token", which begins with `xoxb-`, into the `SLACK_BOT_TOKEN` environment variable. Then, from the **Basic Information** page, copy the "Signing Secret" into the `SLACK_WEBHOOK_SECRET` environment variable:

```ini
SLACK_BOT_TOKEN=xoxb-your-bot-token
SLACK_WEBHOOK_SECRET=your-signing-secret
```

Add both variables to your environment in Laravel Cloud and redeploy. Then, on the **App Manifest** page, click **Click here to verify** in the warning. Slack calls your webhook and Converse answers the challenge. If the verification fails, confirm that you redeployed after adding the secret and that the bot name in the URL matches the name registered in `routes/bot.php`.

Finally, invite the bot to each channel it should listen to by sending `/invite @weather` in that channel. The bot receives direct messages without an invitation.

Now, mention the bot in one of those channels. The bot shows a typing indicator with the name of each tool it runs, then replies in the thread.

The manifest also includes the scopes and events for slash commands, emoji reactions, file uploads, and group conversations. The [Converse documentation](https://github.com/laravel/converse) covers each of these features, along with Telegram. To listen on Telegram too, add it to the bot's connections using `->connection('slack', 'telegram')`.

### Testing the Agent

Unit tests are stored in `tests/Unit` and follow the structure of your `app` directory. Evals are tests that grade the agent's real answers, and they are stored in `tests/Evals`:

```php
use App\Ai\Agents\Assistant;

it('reports the weather for a city', function () {
    expect(Assistant::class)
        ->prompt('Do I need a jacket in Lisbon?')
        ->toBeCorrect(expected: 'A current temperature for Lisbon');
});
```

To run the tests and the evals, use the `test` Composer script:

```bash
composer test
```

Evals call your AI provider, so they require an API key and your provider bills each run.

## Next Steps

The [Laravel AI SDK documentation](https://laravel.com/docs/ai-sdk) covers the rest of the agent API, including structured output, tool approval, provider failover, testing with fakes, and the generation of images, audio, transcriptions, and embeddings.

The [Laravel Converse documentation](https://github.com/laravel/converse) covers cards, slash commands, reactions, attachments, Telegram, custom drivers, and testing bots with `Converse::fake`. Its "AI Agents" section explains conversation memory, the thread tools Converse gives the agent, approval cards, steering, and scheduled turns.

## Contributing

Thank you for considering contributing to Agent Kit! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Agent Kit, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

Agent Kit is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
