Picture
=======

Helper for work with images.

[![Code style](https://github.com/stanislav-janu/picture/actions/workflows/code_style.yml/badge.svg)](https://github.com/stanislav-janu/picture/actions/workflows/code_style.yml)
[![Tester](https://github.com/stanislav-janu/picture/actions/workflows/tester.yml/badge.svg)](https://github.com/stanislav-janu/picture/actions/workflows/tester.yml)
[![PhpStan](https://github.com/stanislav-janu/picture/actions/workflows/static_analysis.yml/badge.svg)](https://github.com/stanislav-janu/picture/actions/workflows/static_analysis.yml)

[![Latest Stable Version](https://poser.pugx.org/stanislav-janu/picture/v/stable)](https://packagist.org/packages/stanislav-janu/picture)
[![Total Downloads](https://poser.pugx.org/stanislav-janu/picture/downloads)](https://packagist.org/packages/stanislav-janu/picture)
[![License](https://poser.pugx.org/stanislav-janu/picture/license)](https://packagist.org/packages/stanislav-janu/picture)

Focus point
-----------

In `Image::Cover` mode the cutout can keep a point of interest of the image. The point is in percent
of the image width and height (`0` is the left or top edge, `100` the right or bottom edge):

```php
use JanuSoftware\FocusPoint;
use Nette\Utils\Image;

$picture->resize('/files/photo.jpg', 800, 450, Image::Cover, 'webp', new FocusPoint(66, 45));
// /thumbnails/800x450/3/e_733f…_f66-45.webp
```

A `JanuSoftware\FocusResolver` set by `Picture::setFocusResolver()` gives the point for every
`Image::Cover` call without one. `resolveFocus: false` crops from the center whatever the point is.
Other modes ignore the point. Calls without a point, and with the center `50 / 50`, keep the file name
`e_{md5}.{extension}`, so existing thumbnails stay valid; a point adds `_f{x}-{y}` to the name.

The same percentage works for CSS `object-position: x% y%`, so a frame with another aspect ratio
cropped by the browser keeps the point in the same place.
