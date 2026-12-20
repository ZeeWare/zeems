<?php

namespace App\Blocks;

use RuntimeException;

/** A block whose content cannot be saved as it is. The message is shown to the editor. */
class InvalidBlock extends RuntimeException {}
