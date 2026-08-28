<?php

namespace App\Ai\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\RemembersConversations as RemembersConversationsContract;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;

class MyAgent implements Agent, HasTools, RemembersConversationsContract
{
    use Promptable, RemembersConversations;

    /**
     * Get the tools available to the agent.
     *
     * @return list<Tool|ProviderTool|Agent>
     */
    public function tools(): iterable
    {
        return [];
    }
}
