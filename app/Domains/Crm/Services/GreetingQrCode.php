<?php

namespace App\Domains\Crm\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class GreetingQrCode
{
    public function svg(string $url, int $size = 280): string
    {
        $writer = new Writer(
            new ImageRenderer(
                new RendererStyle($size, 1),
                new SvgImageBackEnd,
            )
        );

        return $writer->writeString($url);
    }
}
