<?php

/**
 * Test: Picture resize with focus point.
 */

declare(strict_types=1);

use JanuSoftware\FocusPoint;
use JanuSoftware\FocusResolver;
use JanuSoftware\Picture;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageColor;
use Tester\Assert;

ini_set('memory_limit', '64M');

require_once __DIR__ . '/bootstrap.php';


final class SpyResolver implements FocusResolver
{
	public int $calls = 0;


	public function __construct(
		private readonly ?FocusPoint $point,
	) {
	}


	public function resolve(string $file): ?FocusPoint
	{
		$this->calls++;
		return $this->point;
	}
}


/**
 * Image with 20 px stripes on its edges: red left, blue right, green top, yellow bottom.
 */
function stripedImage(string $file, int $width, int $height): void
{
	$image = Image::fromBlank($width, $height, ImageColor::rgb(255, 255, 255));
	$image->filledRectangleWH(0, 0, 20, $height, ImageColor::rgb(255, 0, 0));
	$image->filledRectangleWH($width - 20, 0, 20, $height, ImageColor::rgb(0, 0, 255));
	$image->filledRectangleWH(20, 0, $width - 40, 20, ImageColor::rgb(0, 255, 0));
	$image->filledRectangleWH(20, $height - 20, $width - 40, 20, ImageColor::rgb(255, 255, 0));
	$image->save($file, null, Image::PNG);
}


/**
 * @return array{int, int, int}
 */
function rgbAt(string $file, int $x, int $y): array
{
	$color = Image::fromFile($file)->colorAt($x, $y);
	return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
}


$root = __DIR__ . '/temp/focus';
FileSystem::delete($root);
FileSystem::createDir($root);
stripedImage($root . '/wide.png', 400, 100);
stripedImage($root . '/tall.png', 100, 400);

$picture = new Picture($root);
$picture->setSharpenAfterResize(false);
$md5 = md5('/wide.png');
$dir = '/thumbnails/100x100/' . substr($md5, 2, 1);


// File name: without point and with the center the same as before, with a point a suffix.
Assert::same($dir . '/e_' . $md5 . '.png', $picture->resize('/wide.png', 100, 100, Image::Cover));
Assert::same($dir . '/e_' . $md5 . '.png', $picture->resize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(50, 50)));
Assert::same($dir . '/e_' . $md5 . '_f66-45.png', $picture->resize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(66, 45)));
Assert::true($picture->isResize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(66, 45)));
Assert::false($picture->isResize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(10, 45)));


// Cutout with point 0/0 takes the left and top edge, 100/100 the right and bottom edge.
$left = $root . $picture->resize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(0, 0));
Assert::same([255, 0, 0], rgbAt($left, 2, 50));
Assert::same([255, 255, 255], rgbAt($left, 97, 50));

$right = $root . $picture->resize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(100, 100));
Assert::same([0, 0, 255], rgbAt($right, 97, 50));
Assert::same([255, 255, 255], rgbAt($right, 2, 50));

$top = $root . $picture->resize('/tall.png', 100, 100, Image::Cover, null, new FocusPoint(0, 0));
Assert::same([0, 255, 0], rgbAt($top, 50, 2));
Assert::same([255, 255, 255], rgbAt($top, 50, 97));

$bottom = $root . $picture->resize('/tall.png', 100, 100, Image::Cover, null, new FocusPoint(100, 100));
Assert::same([255, 255, 0], rgbAt($bottom, 50, 97));
Assert::same([255, 255, 255], rgbAt($bottom, 50, 2));

$center = $root . $picture->resize('/wide.png', 100, 100, Image::Cover);
Assert::same([255, 255, 255], rgbAt($center, 2, 50));
Assert::same([255, 255, 255], rgbAt($center, 97, 50));


// Resolver gives the point when none is passed.
$resolver = new SpyResolver(new FocusPoint(0, 0));
$picture->setFocusResolver($resolver);
Assert::same($dir . '/e_' . $md5 . '_f0-0.png', $picture->resize('/wide.png', 100, 100, Image::Cover));
Assert::same(1, $resolver->calls);

// An explicit point wins over the resolver.
Assert::same($dir . '/e_' . $md5 . '_f100-100.png', $picture->resize('/wide.png', 100, 100, Image::Cover, null, new FocusPoint(100, 100)));
Assert::same(1, $resolver->calls);

// resolveFocus: false never asks the resolver and crops from the center.
Assert::same($dir . '/e_' . $md5 . '.png', $picture->resize('/wide.png', 100, 100, Image::Cover, null, null, false));
Assert::same($dir . '/e_' . $md5 . '.png', $picture->resize('/wide.png', 100, 100, Image::Cover, 'png', new FocusPoint(10, 10), resolveFocus: false));
Assert::false($picture->isResize('/tall.png', 100, 100, Image::Cover, null, null, false));
Assert::same(1, $resolver->calls);

// Other modes ignore the point and never ask the resolver.
Assert::same('/thumbnails/50x/' . substr($md5, 2, 1) . '/n_' . $md5 . '.png', $picture->resize('/wide.png', 50, null, Image::OrSmaller, null, new FocusPoint(10, 10)));
Assert::same(1, $resolver->calls);

// Resolver without a point gives the file name without suffix.
$picture->setFocusResolver(new SpyResolver(null));
Assert::same($dir . '/e_' . $md5 . '.png', $picture->resize('/wide.png', 100, 100, Image::Cover));
$picture->setFocusResolver(null);


// Point out of range.
Assert::exception(static fn() => new FocusPoint(101, 0), InvalidArgumentException::class);
Assert::exception(static fn() => new FocusPoint(0, -1), InvalidArgumentException::class);
Assert::true((new FocusPoint(50, 50))->isCenter());
Assert::false((new FocusPoint(50, 51))->isCenter());

FileSystem::delete($root);
