<?php

declare(strict_types=1);

namespace JanuSoftware;

use Imagick;
use ImagickException;
use Nette\Http\Url;
use Nette\InvalidArgumentException;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageException;
use Nette\Utils\Strings;
use Nette\Utils\UnknownImageFileException;
use Safe\Exceptions\FilesystemException;
use function Safe\getimagesize;
use function Safe\ini_get;
use function Safe\tempnam;


/**
 * Class Picture
 */
class Picture
{
	// MB
	private const int MemoryReserve = 20;

	private bool $sharpenAfterResize = true;

	private ?FocusResolver $focusResolver = null;


	public function __construct(
		private readonly string $rootPath,
		private readonly string $reducedDir = '/thumbnails',
		private readonly string $blurredDir = '/blurred',
	) {
	}


	public function setSharpenAfterResize(bool $sharpenAfterResize = true): void
	{
		$this->sharpenAfterResize = $sharpenAfterResize;
	}


	/**
	 * Resolver asked for the focus point of a file when resize() in Image::Cover mode gets none.
	 */
	public function setFocusResolver(?FocusResolver $resolver): void
	{
		$this->focusResolver = $resolver;
	}


	/**
	 * Focus point applied to the cutout: only in Image::Cover mode, never the center
	 * (the center gives the same image as no point).
	 */
	private function focusFor(string $file, int $flag, ?FocusPoint $focus, bool $resolveFocus): ?FocusPoint
	{
		if ($flag !== Image::Cover || !$resolveFocus) {
			return null;
		}

		if (!$focus instanceof FocusPoint && $this->focusResolver instanceof FocusResolver) {
			$focus = $this->focusResolver->resolve($file);
		}

		return !$focus instanceof FocusPoint || $focus->isCenter() ? null : $focus;
	}


	/**
	 * @return array<string>
	 */
	private function settings(
		string $file,
		string $extension,
		?int $width = null,
		?int $height = null,
		int $flag = Image::OrSmaller,
		?FocusPoint $focus = null,
	): array
	{
		$prefixes = [
			Image::Cover => 'e',
			Image::OrSmaller => 'n',
			Image::OrBigger => 'f',
			Image::Stretch => 's',
			Image::ShrinkOnly => 'so',
		];

		$md5 = md5($file);

		$focusSuffix = $focus instanceof FocusPoint ? '_f' . $focus->x . '-' . $focus->y : '';
		$fileName = $prefixes[$flag] . '_' . $md5 . $focusSuffix . '.' . $extension;
		$dir = DIRECTORY_SEPARATOR . $width . 'x' . $height . DIRECTORY_SEPARATOR . Strings::substring($md5, 2, 1);
		$fileUri = $dir . DIRECTORY_SEPARATOR . $fileName;

		return [
			'fileName' => $fileName,
			'fileUri' => $this->reducedDir . $fileUri,
			'file' => $this->rootPath . $this->reducedDir . $fileUri,
			'path' => $this->reducedDir . $dir,
			'dir' => $this->rootPath . $this->reducedDir . $dir,
		];
	}


	/**
	 * @return array<string>
	 */
	private function blurSettings(string $file, string $extension, int $depth): array
	{
		$md5 = md5($file);

		$fileName = $depth . '_' . $md5 . '.' . $extension;
		$dir = DIRECTORY_SEPARATOR . Strings::substring($md5, 2, 1);
		$fileUri = $dir . DIRECTORY_SEPARATOR . $fileName;

		return [
			'fileName' => $fileName,
			'fileUri' => $this->blurredDir . $fileUri,
			'file' => $this->rootPath . $this->blurredDir . $fileUri,
			'path' => $this->blurredDir . $dir,
			'dir' => $this->rootPath . $this->blurredDir . $dir,
		];
	}


	/**
	 * In Image::Cover mode the cutout keeps the focus point: the given one, or the one from the focus
	 * resolver when none is given. $resolveFocus = false crops from the center whatever the point is.
	 *
	 * @throws PictureException
	 * @param int<0, 15> $flag
	 */
	public function resize(
		string $file,
		?int $width = null,
		?int $height = null,
		int $flag = Image::OrSmaller,
		?string $outputFormat = null,
		?FocusPoint $focus = null,
		bool $resolveFocus = true,
	): string
	{
		$url = new Url($file);
		if ($outputFormat === null) {
			$extension = pathinfo($url->getPath(), PATHINFO_EXTENSION);
			if (Strings::length($extension) === 0) {
				throw new PictureException('No file extension found.');
			}
		} else {
			$extension = $outputFormat;
		}

		$extension = Strings::lower($extension);

		if ($width === null && $height === null) {
			throw new PictureException('Must be filled width or height parameter.');
		}

		if (!in_array($extension, ['jpg', 'png', 'jpeg', 'webp', 'gif', 'jfif'], true)) {
			throw new PictureException('Extension ' . $extension . ' is not allowed.');
		}

		$focus = $this->focusFor($file, $flag, $focus, $resolveFocus);
		$settings = $this->settings($file, $extension, $width, $height, $flag, $focus);

		if (!file_exists($settings['file'])) {
			$isUrl = false;
			$mainFile = $this->rootPath . urldecode($file);
			if (Strings::substring(Strings::lower($file), 0, 4) === 'http') {
				$tmpFile = tempnam(sys_get_temp_dir(), 'picture_');
				FileSystem::copy($file, $tmpFile);
				$mainFile = $tmpFile;
				$isUrl = true;
			} elseif (!file_exists($mainFile)) {
				throw new PictureException('File is not exists.');
			}

			try {
				$getImageSize = getimagesize($mainFile);
				if ($getImageSize === null) {
					throw new PictureException('Image size could not be determined.');
				}
				[$ow, $oh] = $getImageSize;
			} catch (\Safe\Exceptions\ImageException $e) {
				throw new PictureException($e->getMessage(), 0, $e);
			}

			if ($flag === Image::Cover && $width === null) {
				$width = $ow;
			}

			if ($flag === Image::Cover && $height === null) {
				$height = $oh;
			}

			if (($ow <= $width || $oh <= $height) && $flag !== Image::Cover) {
				if ($isUrl) {
					FileSystem::copy($file, $settings['file']);
					return $settings['fileUri'];
				}
				return $file;
			}

			self::canResize($ow, $oh, $width, $height, true);

			if (!is_dir($settings['dir'])) {
				FileSystem::createDir($settings['dir']);
			}

			try {
				$image = Image::fromFile($mainFile);
				if ($focus instanceof FocusPoint) {
					$image->resize($width, $height, Image::OrBigger);
					$image->crop($focus->x . '%', $focus->y . '%', (int) $width, (int) $height);
				} else {
					$image->resize($width, $height, $flag);
				}

				if ($this->sharpenAfterResize) {
					$image->sharpen();
				}

				$resource = $image->getImageResource();
				if (in_array($extension, ['jpg', 'jpeg'], true)) {
					imageinterlace($resource, true);
				} // Progressive JPEG

				$iw = $image->getWidth();
				$quality = 85;
				if ($iw >= 1024) {
					$quality = 75;
				}
				if ($iw >= 1920) {
					$quality = 65;
				}
				if ($iw >= 2560) {
					$quality = 50;
				}

				if ($extension === 'png') {
					$type = Image::PNG;
				} elseif ($extension === 'gif') {
					$type = Image::GIF;
				} elseif ($extension === 'webp') {
					$type = Image::WEBP;
				} else {
					$type = Image::JPEG;
				}

				$image->save($settings['file'], $quality, $type);
			} catch (UnknownImageFileException | ImageException | InvalidArgumentException | FilesystemException $e) {
				throw new PictureException($e->getMessage(), 0, $e);
			}
		}

		return $settings['fileUri'];
	}


	/**
	 * @throws PictureException
	 */
	public function blur(string $file, int $depth = 10): string
	{
		if (!class_exists('Imagick')) {
			throw new PictureException('For blurring images is required ext-imagick.');
		}

		$url = new Url($file);
		$extension = pathinfo($url->getPath(), PATHINFO_EXTENSION);
		if (Strings::length($extension) === 0) {
			throw new PictureException('No file extension found.');
		}

		$settings = $this->blurSettings($file, $extension, $depth);

		if (!file_exists($settings['file'])) {
			$mainFile = $this->rootPath . $file;
			if (Strings::substring(Strings::lower($file), 0, 4) === 'http') {
				$mainFile = tempnam(sys_get_temp_dir(), 'picture_');
				FileSystem::copy($file, $mainFile);
			} elseif (!file_exists($mainFile)) {
				throw new PictureException('File is not exists.');
			}

			if (!is_dir($settings['dir'])) {
				FileSystem::createDir($settings['dir']);
			}

			try {
				$image = Image::fromFile($mainFile);

				$resource = $image->getImageResource();
				if (in_array($extension, ['jpg', 'jpeg'], true)) {
					imageinterlace($resource, true);
				} // Progressive JPEG

				$iw = $image->getWidth();
				$quality = 70;
				if ($iw >= 1920) {
					$quality = 60;
				}
				if ($iw >= 2560) {
					$quality = 50;
				}

				$image->save($settings['file'], $quality);

				$image = new Imagick($settings['file']);
				for ($x = 1; $x <= $depth; $x++) {
					$image->blurImage(10, 3);
				}
				$image->writeImage($settings['file']);
			} catch (UnknownImageFileException | ImagickException | InvalidArgumentException | ImageException $e) {
				throw new PictureException($e->getMessage(), 0, $e);
			}
		}

		return $settings['fileUri'];
	}


	/**
	 * @throws PictureException
	 */
	public static function canResize(int $ow, int $oh, ?int $nw = null, ?int $nh = null, bool $throws = false): bool
	{
		if ($nw === null && $nh === null) {
			if ($throws) {
				throw new PictureException('Must be filled width or height parameter.');
			}

			return false;
		}

		// bytes, '2G' and '512M' included
		$imi = ini_parse_quantity(ini_get('memory_limit'));

		if ($imi === -1) {
			return true;
		}

		if ($imi <= 0) {
			if ($throws) {
				throw new PictureException(sprintf('Available memory is %s MB.', number_format($imi / 1024 / 1024, 0)));
			}

			return false;
		}

		$memory_limit = $imi - 1024 * 1024 * self::MemoryReserve;
		$constant = 3 * 1.8;

		if ($nw !== null) {
			$nh = $nw * ($oh / $ow);
		} else {
			$nw = $nh * ($ow / $oh);
		}

		$original_memory = $ow * $oh * $constant;
		$resize_memory = $nw * $nh * $constant;

		$need_memory = $original_memory + $resize_memory;

		if ($throws && $memory_limit < $need_memory) {
			throw new PictureException(sprintf('Available memory is %s MB and needed memory is %s MB.', number_format($memory_limit / 1024 / 1024, 0), number_format($need_memory / 1024 / 1024, 0)));
		}

		return $memory_limit >= $need_memory;
	}


	public function isResize(
		string $file,
		?int $width = null,
		?int $height = null,
		int $flag = Image::OrSmaller,
		?string $outputFormat = null,
		?FocusPoint $focus = null,
		bool $resolveFocus = true,
	): bool
	{
		$url = new Url($file);
		if ($outputFormat === null) {
			$extension = pathinfo($url->getPath(), PATHINFO_EXTENSION);
			if (Strings::length($extension) === 0) {
				return false;
			}
		} else {
			$extension = $outputFormat;
		}
		$extension = Strings::lower($extension);
		if (Strings::length($extension) > 1) {
			$focus = $this->focusFor($file, $flag, $focus, $resolveFocus);
			return file_exists($this->settings($file, $extension, $width, $height, $flag, $focus)['file']);
		}

		return false;
	}


	public function isBlurred(string $file, int $depth = 10): bool
	{
		$url = new Url($file);
		$extension = pathinfo($url->getPath(), PATHINFO_EXTENSION);
		if (Strings::length($extension) > 1) {
			return file_exists($this->blurSettings($file, $extension, $depth)['file']);
		}

		return false;
	}
}
