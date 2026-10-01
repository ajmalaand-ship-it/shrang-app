<?php

namespace App\Services;

use RuntimeException;

/** A clip's media files could not be moved to the disk its new state requires. */
final class MediaMoveFailed extends RuntimeException {}
