<?php

namespace App\Exceptions\Restaurant;

use RuntimeException;

/** An upload that is not an acceptable image (type, size, dimensions or content). */
class UnsafeUpload extends RuntimeException {}
