<?php

namespace ZeemsPlugins\Callout;

use App\Plugins\PluginApi;

class Plugin extends \App\Plugins\Plugin
{
    public function boot(PluginApi $zee): void
    {
        $zee->block(new CalloutBlock);

        // The block's styles. Themes can restyle .zeems-callout as they like.
        $zee->head(fn () => '<link rel="stylesheet" href="'.e($zee->asset('callout.css')).'">');
    }
}
