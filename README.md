# AI: Getting Started

- [Introduction](#ai-introduction)
- [Adding AI to an Existing Application](#adding-ai-to-an-existing-application)
- [Building a New Agent](#building-a-new-agent)

<a name="ai-introduction"></a>
## Introduction

Laravel provides first-party packages for building AI into your applications, whether you are adding a single AI feature to an existing application or building an agent from the ground up. Each package handles one part of the work, and you may use them on their own or together:

<div class="content-list" markdown="1">

- [Laravel AI SDK](/docs/{{version}}/ai-sdk) provides a unified API for AI providers such as OpenAI, Anthropic, and Gemini. You will use the AI SDK to write agents and their tools, generate images, transcribe audio, create embeddings, and more.
- [Laravel Converse](/docs/{{version}}/converse) connects your agents to Slack, Telegram, GitHub, and a chat on your application's own pages.
- [Laravel MCP](/docs/{{version}}/mcp) allows AI clients, such as ChatGPT and Claude, to interact with your application, and allows your agents to use the tools of other MCP servers.
- [Laravel Boost](/docs/{{version}}/boost) helps coding agents, such as Claude Code and Cursor, write high-quality Laravel code.

</div>

Typically, where you start depends on whether you are adding AI to an existing application or building a new agent.

<a name="adding-ai-to-an-existing-application"></a>
## Adding AI to an Existing Application

If you would like to add AI to an existing Laravel application, you should start with the [AI SDK](/docs/{{version}}/ai-sdk). The AI SDK is all you need to use AI within your application's code, such as to summarize documents, classify support tickets, or answer questions using your own data.

If you would also like your agents to talk with your users in Slack, Telegram, GitHub, or a chat on your application's pages, you may add [Converse](/docs/{{version}}/converse) to your application. Converse is optional, and you may add it at any time.

In addition, if you would like AI clients such as ChatGPT and Claude to interact with your application, such as to read your application's data or to take actions on behalf of your users, you may add [Laravel MCP](/docs/{{version}}/mcp). Using Laravel MCP, you may expose your application's features as tools, resources, and prompts that these clients may use. Laravel MCP also works in the other direction: your agents may [connect to other MCP servers](/docs/{{version}}/mcp#client), such as GitHub or Linear, and use their tools.

<a name="building-a-new-agent"></a>
## Building a New Agent

**If you are building a new agent, you should start from [Agent Kit](/docs/{{version}}/agent-kit).** Agent Kit is a new Laravel application starter kit that comes with everything an agent needs already installed and configured: the AI SDK for writing your agent and its tools, Converse for connecting it to Slack, Telegram, and GitHub, Laravel MCP for using the tools of MCP servers, and Laravel Boost for your coding agents. Conversation memory, webhooks, and queue processing are also ready to go.

Instead of installing and configuring each package yourself, you create one application with a single command and start writing your agent right away.

Agent Kit does not include a web interface. If your agent should also chat with users on your application's own pages, you should start from one of Laravel's [starter kits](/docs/{{version}}/starter-kits) and add the AI SDK and Converse instead.

---

# Agent Kit

- [Introduction](#introduction)
- [Creating an Application](#creating-an-application)
    - [Configuring Your AI Provider](#configuring-your-ai-provider)
    - [Application Structure](#application-structure)
- [Building Your First Agent](#building-your-first-agent)
    - [Writing the Instructions](#writing-the-instructions)
    - [Giving the Agent a Tool](#giving-the-agent-a-tool)
    - [Registering the Bot](#registering-the-bot)
    - [Chatting With the Agent](#chatting-with-the-agent)
    - [Evaluating the Agent](#evaluating-the-agent)
    - [Deploying the Agent](#deploying-the-agent)
    - [Connecting the Agent to Slack](#connecting-the-agent-to-slack)
- [Next Steps](#next-steps)

<a name="introduction"></a>
## Introduction

[Agent Kit](https://github.com/laravel/agent-kit) gives you a head start on building AI agents that work alongside your team in Slack, Telegram, and GitHub. Agent Kit is built on the [Laravel AI SDK](/docs/{{version}}/ai-sdk), which you will use to write your agents and their tools, and [Laravel Converse](/docs/{{version}}/converse), which connects your agents to chat platforms. Conversation memory, webhooks, and queue processing are already configured, so you may focus on building your agent.

Agent Kit does not include a frontend or authentication. If you would like to chat with an agent from your own application's pages, you may start from one of Laravel's [starter kits](/docs/{{version}}/starter-kits) and follow the Converse [web chat documentation](/docs/{{version}}/converse#web-chat).

<a name="creating-an-application"></a>
## Creating an Application

Agent Kit requires PHP 8.4 or higher. To create a new Agent Kit application, you may use Composer's `create-project` command:

```shell
composer create-project laravel/agent-kit my-agent
```

The command will install your application's dependencies, create its `.env` file and SQLite database, generate its application key, and run its database migrations. Then, the command will run the [Laravel Boost](/docs/{{version}}/boost) installer, which asks which coding agents you use, such as Claude Code or Cursor, and teaches them how to work with the AI SDK and Converse.

<a name="configuring-your-ai-provider"></a>
### Configuring Your AI Provider

By default, Agent Kit uses OpenAI, so you should add your OpenAI API key to your application's `.env` file:

```ini
OPENAI_API_KEY=sk-your-key
```

Of course, you may use any provider that the [AI SDK supports](/docs/{{version}}/ai-sdk#provider-support). For example, if you would like to use Anthropic, you may set the `ANTHROPIC_API_KEY` environment variable and change the `default` option in your application's `config/ai.php` configuration file to `anthropic`.

<a name="application-structure"></a>
### Application Structure

Agent Kit uses Laravel's [standard directory structure](/docs/{{version}}/structure), along with the following additions:

<div class="content-list" markdown="1">

- `app/Ai/Agents` contains your agents. A new application includes an `Assistant` agent.
- `app/Ai/Tools` contains the tools your agents may use. This directory will be created the first time you run the `make:tool` Artisan command.
- `routes/bot.php` is where you register the bots that connect your agents to chat platforms.
- `tests/Evals` contains evals, which are tests that grade your agent's answers.

</div>

<a name="building-your-first-agent"></a>
## Building Your First Agent

In the following example, we will build an agent that answers questions about the weather in Slack.

<a name="writing-the-instructions"></a>
### Writing the Instructions

A new application includes an agent at `app/Ai/Agents/Assistant.php`. The agent class defines the instructions the agent follows and the tools it may use:

```php
<?php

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
        return <<<'MD'
        You are a helpful assistant.
        MD;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return [
            // ...Mcp::client('github')->tools(),
        ];
    }
}
```

The [`RemembersConversations`](/docs/{{version}}/ai-sdk#remembering-conversations) trait stores the agent's conversations in your database, so the agent will remember the earlier messages of each Slack thread.

An agent's instructions may be a string or a [Blade view](/docs/{{version}}/blade). Using a view allows the instructions to include application data, such as today's date. Since Agent Kit does not include a `resources` directory, you will need to create the `resources/views/instructions/assistant.blade.php` file yourself:

```blade
You are a weather assistant for a team spread across many cities.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two. You are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

Then, return the view from the agent's `instructions` method:

```php
/**
 * Get the instructions that the agent should follow.
 */
public function instructions(): Stringable|string
{
    return view('instructions.assistant');
}
```

<a name="giving-the-agent-a-tool"></a>
### Giving the Agent a Tool

Tools allow an agent to read data and take actions. Without a tool, the agent only knows what its model learned during training, so it has no way of knowing today's weather. To create a tool, you may use the `make:tool` Artisan command:

```shell
php artisan make:tool CurrentWeatherTool
```

A tool has a description, a schema for its arguments, and a `handle` method that performs the tool's work. Our tool will retrieve the current weather from [Open-Meteo](https://open-meteo.com), which is free and does not require an API key. Replace the contents of `app/Ai/Tools/CurrentWeatherTool.php` with the following code:

```php
<?php

namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CurrentWeatherTool implements Tool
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

As you can see, the first request finds the city's coordinates, while the second request retrieves the weather at those coordinates. If the city cannot be found, the tool will return a message, allowing the model to ask the user to check the spelling. The model will read the tool's description and the descriptions of its arguments to decide when to use the tool.

Next, return the tool from the agent's `tools` method:

```php
use App\Ai\Tools\CurrentWeatherTool;

/**
 * Get the tools available to the agent.
 *
 * @return list<Agent|Tool|ProviderTool>
 */
public function tools(): iterable
{
    return [
        new CurrentWeatherTool,
    ];
}
```

Finally, the model knows each tool by its class name, so you may tell the agent to use the `CurrentWeatherTool` tool. Replace the contents of `resources/views/instructions/assistant.blade.php` with the following instructions:

```blade
You are a weather assistant for a team spread across many cities.

Use the `CurrentWeatherTool` tool before answering any question about the weather.
It is your only source, so never answer from memory.

Answer questions about the weather and nothing else. Keep replies to a
sentence or two. You are talking in a chat window, not writing a report.
Always name the city a reading is for.

Today is {{ now()->toFormattedDateString() }}.
```

<a name="registering-the-bot"></a>
### Registering the Bot

A [bot](/docs/{{version}}/converse#defining-bots) connects an agent to chat platforms. Bots are registered in your application's `routes/bot.php` file, and each bot has a name, an agent, and the connections it listens on. A new application registers the `Assistant` agent as the `assistant` bot without any connections. Replace the contents of the file with the following code, which renames the bot to `weather` and adds the `slack` connection:

```php
<?php

use App\Ai\Agents\Assistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('weather', Assistant::class)
    ->connection('slack');
```

The bot's name is part of its webhook URL, so this bot will receive Slack events at `/converse/weather/slack`. The agent will answer mentions and direct messages. Once someone mentions the bot in a thread, the bot will subscribe to the thread, so follow-up messages do not need another mention.

To confirm the bot has been registered, you may run the `converse:list` Artisan command:

```shell
php artisan converse:list
```

The command will list the `weather` bot as an `agent` bot that listens on the `slack` and `terminal` connections. Every bot listens on the `terminal` connection, which is used by the `converse:chat` command:

```text
+---------+-------+-------------------------+-----------------+----------+-----------+
| Bot     | Kind  | Handlers                | Connections     | Debounce | Schedules |
+---------+-------+-------------------------+-----------------+----------+-----------+
| weather | agent | App\Ai\Agents\Assistant | slack, terminal | 0s       | -         |
+---------+-------+-------------------------+-----------------+----------+-----------+
```

<a name="chatting-with-the-agent"></a>
### Chatting With the Agent

Before we connect the agent to Slack, we will chat with it in the terminal using the `converse:chat` Artisan command. Chatting from the terminal does not require a queue worker, a deployment, or a Slack App:

```shell
php artisan converse:chat weather
```

Type a message, and the command will display each tool the agent uses, followed by the agent's answer, the number of output tokens, and the time the answer took:

```text
 ┌ You ─────────────────────────────────────────────────────────┐
 │ Do I need a jacket in Lisbon?                                │
 └──────────────────────────────────────────────────────────────┘

  ⋮ is thinking...
  ⋮ Running CurrentWeatherTool...
  ⏺ CurrentWeatherTool(city: "Lisbon") 812ms
    ⎿ Lisbon, Portugal: 18.4°C, wind 12.6 km/h.

  weather ───────────────────────────────────────────────────────
  It is 18°C and breezy in Lisbon, so a light jacket is enough.

  498 tokens · 2.4s
```

To leave the chat, type `exit` or press the escape key.

<a name="evaluating-the-agent"></a>
### Evaluating the Agent

Evals send real prompts to your agent and grade its answers. Agent Kit includes [Pest's](https://pestphp.com) evals plugin, which provides the `toSatisfy` expectation. This expectation asks a model to grade whether the agent's answer meets the criteria you describe. A new application includes an example eval in `tests/Evals/AssistantTest.php`. Replace its contents with the following eval:

```php
<?php

use App\Ai\Agents\Assistant;

it('reports the weather for a city', function () {
    expect(Assistant::class)
        ->prompt('Do I need a jacket in Lisbon?')
        ->toSatisfy('Gives the current temperature in Lisbon');
});
```

An eval prompts the `Assistant` class directly, outside of a chat, so the agent will not receive the [tools that Converse provides](/docs/{{version}}/converse#agent-tools) in a thread, such as `ListMessages`.

By default, Pest will skip your evals. You may run them by passing the `--evals` option to the `test` Composer script:

```shell
composer test -- --evals
```

> [!WARNING]
> Evals send real requests to your AI provider, and each answer is graded using OpenAI, so each run will incur API costs. If you would like to grade answers using another provider, you may set the `PEST_EVALS_LARAVEL_SCORING_PROVIDER` and `PEST_EVALS_LARAVEL_SCORING_MODEL` environment variables.

<a name="deploying-the-agent"></a>
### Deploying the Agent

Slack sends a verification request to your webhook URL, so your application must be available at a public HTTPS URL before we connect it to Slack. For this reason, you should deploy your application to [Laravel Cloud](https://cloud.laravel.com) with a database and a queue worker. A queue worker is required since Converse handles each Slack event on your queue.

Laravel Cloud deploys your application from a Git repository, so you should push your application to GitHub, GitLab, or Bitbucket and create a Laravel Cloud application from the repository. Then, attach a database to the application's environment and enable a queue worker.

> [!NOTE]
> If you would like to try your agent in Slack before deploying it, you may run the `composer run dev` command, which starts a development server and a queue worker. This command requires [Node.js](https://nodejs.org), since it runs the development processes using `npx`. Then, expose the server using a tunnel such as [Expose](https://expose.dev), [ngrok](https://ngrok.com), or [Cloudflare Tunnel](https://developers.cloudflare.com/tunnel/). When the setup command below asks for your application's URL, enter the tunnel's HTTPS URL.

Once your application has been deployed, add your `OPENAI_API_KEY` value to your Laravel Cloud environment's variables and redeploy your application.

Laravel Cloud provides each environment with a free `laravel.cloud` domain, and you may also attach a custom domain. Your webhook URL consists of the domain followed by the bot's webhook path:

```text
https://weather-agent.laravel.cloud/converse/weather/slack
```

<a name="connecting-the-agent-to-slack"></a>
### Connecting the Agent to Slack

Converse connects your bot to a chat platform using the `converse:setup` Artisan command. Before running the command, the bot must be registered on the platform's connection in your `routes/bot.php` file, since Converse responds to webhooks for any other connection with a `404` status code. Then, run the command with the connection's name:

```shell
php artisan converse:setup slack
```

The command walks you through creating the Slack App, writes its credentials to your `.env` file, and points the Slack App at your bot's webhook URL. Once you have deployed your application, add the variables the command wrote to your Laravel Cloud environment's variables and redeploy. Then, run the command again and enter your deployed URL. You should also run the command again whenever the URL changes.

> [!NOTE]
> If the bot does not reply to a mention, ensure that your environment has a running queue worker and that your `OPENAI_API_KEY` variable has been set.

Next, invite the bot to each channel it should read by sending `/invite @weather` in the channel. The bot receives direct messages without an invitation.

Now, mention the bot in one of those channels. While the tool runs, the bot will display the status "Running CurrentWeatherTool...". Then, the bot will reply in the thread.

The command does not create slash commands, so you should add them on your Slack App's **Slash Commands** page. Running the command again points them at the new URL as well.

<a name="next-steps"></a>
## Next Steps

Now that your agent is answering questions in Slack, you may be wondering what to build next. The [AI SDK documentation](/docs/{{version}}/ai-sdk) covers the rest of the agent API, such as structured output, [human tool approval](/docs/{{version}}/ai-sdk#human-tool-approval), provider failover, and faking agents in tests.

The [Converse documentation](/docs/{{version}}/converse) covers what a bot may do in a chat, such as sending cards, handling slash commands, and reacting to messages. Its [AI agents](/docs/{{version}}/converse#ai-agents) section covers [agent tools](/docs/{{version}}/converse#agent-tools), [tool approvals](/docs/{{version}}/converse#tool-approvals), and [scheduled turns](/docs/{{version}}/converse#scheduled-turns).

If you would like your bot to listen on [Telegram](/docs/{{version}}/converse#telegram) or [GitHub](/docs/{{version}}/converse#github) as well, add its connection to the bot:

```php
use App\Ai\Agents\Assistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('weather', Assistant::class)
    ->connection('slack', 'telegram', 'github');
```

Then, run the `converse:setup` command for each new connection, such as `php artisan converse:setup telegram`.

Agent Kit also includes [Laravel MCP](/docs/{{version}}/mcp). Your application's `config/mcp.php` configuration file already defines MCP clients for servers such as GitHub and Linear. Your agent may use the [tools of these servers](/docs/{{version}}/ai-sdk#mcp-tools) by returning them from its `tools` method:

```php
use App\Ai\Tools\CurrentWeatherTool;
use Laravel\Mcp\Facades\Mcp;

/**
 * Get the tools available to the agent.
 *
 * @return list<Agent|Tool|ProviderTool>
 */
public function tools(): iterable
{
    return [
        new CurrentWeatherTool,
        ...Mcp::client('github')->tools(),
    ];
}
```

The `github` client authenticates using a GitHub personal access token, so you should set the `MCP_GITHUB_TOKEN` environment variable before giving its tools to your agent.
