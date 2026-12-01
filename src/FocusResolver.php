<?php

declare(strict_types=1);

namespace JanuSoftware;


/**
 * Finds the focus point of a file passed to Picture::resize().
 */
interface FocusResolver
{
	public function resolve(string $file): ?FocusPoint;
}
