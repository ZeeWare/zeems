<?php

namespace App\Packages;

use RuntimeException;

/** A package that cannot be read, downloaded, verified or installed. The message is shown in the admin. */
class PackageException extends RuntimeException {}
