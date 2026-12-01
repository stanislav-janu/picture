<?php

declare(strict_types=1);

namespace JanuSoftware;

use InvalidArgumentException;


/**
 * Point of interest of an image in percent of its width and height (0 = left or top edge,
 * 100 = right or bottom edge). Picture::resize() keeps it in the cutout in Image::Cover mode.
 */
final readonly class FocusPoint
{
	public function __construct(
		public int $x,
		public int $y,
	) {
		if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
			throw new InvalidArgumentException(sprintf('Focus point must be between 0 and 100, %d/%d given.', $x, $y));
		}
	}


	public function isCenter(): bool
	{
		return $this->x === 50 && $this->y === 50;
	}
}
