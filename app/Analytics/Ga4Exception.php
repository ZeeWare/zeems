<?php

namespace App\Analytics;

use RuntimeException;

/** A problem talking to Google Analytics. The message is written for the site owner. */
class Ga4Exception extends RuntimeException {}
