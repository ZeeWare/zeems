<?php

namespace App\Mcp;

use App\Models\User;

/**
 * Everything the MCP server offers: ZeeMS's own tools, resources and
 * prompts, and tools from plugins.
 */
class Registry
{
    /** The groups of core tools, each with a static register(Registry). */
    public const CORE = [
        Tools\PageTools::class,
        Tools\EntryTools::class,
        Tools\LanguageTools::class,
        Tools\MediaTools::class,
        Tools\RedirectTools::class,
        Tools\FormTools::class,
        Tools\SiteTools::class,
        Tools\AnalyticsTools::class,
        Tools\UserTools::class,
        Tools\ExtensionTools::class,
        Tools\StoreTools::class,
        Library\Resources::class,
        Library\Prompts::class,
    ];

    /** @var array<string, Tool> */
    private array $tools = [];

    /** @var array<string, string> Plugin slug by tool name. */
    private array $pluginTools = [];

    /** @var array<string, resource> */
    private array $resources = [];

    /** @var array<string, Prompt> */
    private array $prompts = [];

    private bool $loaded = false;

    public function add(Tool $tool): void
    {
        if (isset($this->tools[$tool->name()])) {
            throw new \LogicException("A tool named {$tool->name()} exists already.");
        }

        $this->tools[$tool->name()] = $tool;
    }

    /** A plugin's tool, named "<plugin>_<name>" so plugins cannot replace each other's tools or ZeeMS's. */
    public function addFromPlugin(string $plugin, Tool $tool): void
    {
        $tool = $tool->renamed(str_replace('-', '_', $plugin).'_'.$tool->name());
        $this->add($tool);
        $this->pluginTools[$tool->name()] = $plugin;
    }

    public function addResource(Resource $resource): void
    {
        $this->resources[$resource->uri] = $resource;
    }

    public function addPrompt(Prompt $prompt): void
    {
        $this->prompts[$prompt->name] = $prompt;
    }

    /** @return array<string, Tool> The tools this user may use. */
    public function tools(User $user): array
    {
        $this->load();

        return array_filter($this->tools, fn (Tool $tool) => $tool->allows($user));
    }

    public function tool(string $name): ?Tool
    {
        $this->load();

        return $this->tools[$name] ?? null;
    }

    public function pluginOf(string $tool): ?string
    {
        return $this->pluginTools[$tool] ?? null;
    }

    /** @return array<string, resource> */
    public function resources(User $user): array
    {
        $this->load();

        return array_filter($this->resources, fn (Resource $resource) => $resource->allows($user));
    }

    /** @return array<string, Prompt> */
    public function prompts(User $user): array
    {
        $this->load();

        return array_filter($this->prompts, fn (Prompt $prompt) => $prompt->allows($user));
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;

        // Core tools first, so their names are listed before plugin tools.
        $plugins = $this->tools;
        $this->tools = [];

        foreach (self::CORE as $group) {
            $group::register($this);
        }

        $this->tools += $plugins;
    }
}
