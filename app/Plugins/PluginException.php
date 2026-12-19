<?php

namespace App\Plugins;

use RuntimeException;

/** A plugin that cannot be read, installed, enabled or booted. The message is shown in the admin. */
class PluginException extends RuntimeException {}
