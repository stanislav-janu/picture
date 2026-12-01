<?php

/**
 * Test: Picture::canResize() with memory limit in all ini notations.
 */

declare(strict_types=1);

use JanuSoftware\Picture;
use JanuSoftware\PictureException;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';


ini_set('memory_limit', '2G');
Assert::true(Picture::canResize(1920, 1280, 640));
Assert::true(Picture::canResize(8000, 6000, 1600));

ini_set('memory_limit', '64M');
Assert::true(Picture::canResize(1920, 1280, 640));
Assert::false(Picture::canResize(8000, 6000, 1600));
Assert::exception(
	static fn() => Picture::canResize(8000, 6000, 1600, null, true),
	PictureException::class,
	'Available memory is 44 MB and needed memory is %a% MB.',
);

ini_set('memory_limit', (string) (64 * 1024 * 1024));
Assert::true(Picture::canResize(1920, 1280, 640));
Assert::false(Picture::canResize(8000, 6000, 1600));

ini_set('memory_limit', '-1');
Assert::true(Picture::canResize(20000, 20000, 10000));

Assert::false(Picture::canResize(100, 100));
