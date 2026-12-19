<?php

namespace App\Content;

use RuntimeException;

/** A plugin or theme defines a content type whose handle another type has. */
class CodeTypeConflict extends RuntimeException {}
