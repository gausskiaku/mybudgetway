<?php

namespace App\Modules\Platform;

use App\Modules\Identity\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logo and app icon uploaded by the platform admin, stored on the private
 * local disk under brand/ and served by a route.
 *  - PNG files are decoded and re-encoded with GD (drops any hidden payload).
 *  - SVG logos are sanitised (no scripts, event handlers, external links).
 *  - The app icon (PNG, square) is resized to 192, 512, maskable and 180 px.
 */
class BrandAssets
{
    public const DIR = 'brand';

    public const SIZES = ['icon-192' => [192, false], 'icon-512' => [512, false], 'maskable' => [512, true], 'apple' => [180, false]];

    public function __construct(private Settings $settings) {}

    public function store(string $kind, UploadedFile $file, ?User $by = null): void
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $disk = Storage::disk('local');

        if ($kind === 'logo') {
            if ($ext === 'svg') {
                $disk->put(self::DIR.'/logo.svg', $this->sanitizeSvg((string) file_get_contents($file->getRealPath())));
                $disk->delete(self::DIR.'/logo.png');
                $this->settings->set('brand.logo', 'logo.svg', $by);
            } else {
                $img = $this->loadPng($file);
                $disk->put(self::DIR.'/logo.png', $this->png($img));
                $disk->delete(self::DIR.'/logo.svg');
                $this->settings->set('brand.logo', 'logo.png', $by);
            }

            return;
        }

        if ($ext !== 'png') {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.icon_png')]);
        }
        $img = $this->loadPng($file);
        if (abs(imagesx($img) - imagesy($img)) > 2 || imagesx($img) < 192) {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.icon_square')]);
        }
        foreach (self::SIZES as $name => [$size, $maskable]) {
            $disk->put(self::DIR."/{$name}.png", $this->png($this->resize($img, $size, $maskable)));
        }
        $this->settings->set('brand.icon', '1', $by);
    }

    public function remove(string $kind, ?User $by = null): void
    {
        $disk = Storage::disk('local');
        if ($kind === 'logo') {
            $disk->delete([self::DIR.'/logo.svg', self::DIR.'/logo.png']);
            $this->settings->set('brand.logo', '', $by);
        } else {
            $disk->delete(array_map(fn ($n) => self::DIR."/{$n}.png", array_keys(self::SIZES)));
            $this->settings->set('brand.icon', '', $by);
        }
    }

    public function response(string $name): Response
    {
        $disk = Storage::disk('local');
        $path = match (true) {
            $name === 'logo' => self::DIR.'/'.($this->settings->get('brand.logo') ?: 'none'),
            isset(self::SIZES[$name]) => self::DIR."/{$name}.png",
            default => null,
        };
        abort_unless($path && $disk->exists($path), 404);

        $svg = str_ends_with($path, '.svg');

        return response($disk->get($path), 200, [
            'Content-Type' => $svg ? 'image/svg+xml' : 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
            // An SVG opened directly can never run scripts.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function loadPng(UploadedFile $file): \GdImage
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 4096 || $info[1] > 4096) {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.bad_image')]);
        }
        $img = @imagecreatefrompng($file->getRealPath());
        if (! $img) {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.bad_image')]);
        }
        imagesavealpha($img, true);

        return $img;
    }

    private function resize(\GdImage $src, int $size, bool $maskable): \GdImage
    {
        $out = imagecreatetruecolor($size, $size);
        imagesavealpha($out, true);
        if ($maskable) {
            imagefill($out, 0, 0, imagecolorallocate($out, 0x0B, 0x0D, 0x0F));
            $inner = (int) round($size * 0.8);
            $offset = (int) round(($size - $inner) / 2);
            imagecopyresampled($out, $src, $offset, $offset, 0, 0, $inner, $inner, imagesx($src), imagesy($src));
        } else {
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
        }

        return $out;
    }

    private function png(\GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * Keeps a safe subset of SVG: removes scripts, foreign content, event
     * handlers, external references and CSS that loads URLs.
     */
    public function sanitizeSvg(string $svg): string
    {
        if (strlen($svg) > 512 * 1024 || stripos($svg, '<!ENTITY') !== false || stripos($svg, '<!DOCTYPE') !== false) {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.bad_svg')]);
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $ok || ! $dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
            throw ValidationException::withMessages(['file' => __('admin_settings.errors.bad_svg')]);
        }

        $xpath = new DOMXPath($dom);
        $forbidden = ['script', 'foreignobject', 'iframe', 'embed', 'object', 'audio', 'video', 'image', 'use', 'animate', 'set', 'handler', 'listener'];
        foreach (iterator_to_array($xpath->query('//*')) as $node) {
            /** @var DOMElement $node */
            if (in_array(strtolower($node->localName), $forbidden, true)) {
                $node->parentNode?->removeChild($node);

                continue;
            }
            foreach (iterator_to_array($node->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $value = strtolower(preg_replace('/\s+/', '', $attr->nodeValue));
                if (str_starts_with($name, 'on')
                    || (str_contains($name, 'href') && ! str_starts_with($value, '#'))
                    || str_contains($value, 'javascript:') || str_contains($value, 'url(') && ! str_contains($value, 'url(#')
                    || str_contains($value, 'expression(')) {
                    $node->removeAttributeNode($attr);
                }
            }
        }
        foreach (iterator_to_array($xpath->query('//*[local-name()="style"]')) as $style) {
            if (preg_match('/@import|url\(\s*[\'"]?(?!#)/i', $style->textContent)) {
                $style->parentNode?->removeChild($style);
            }
        }

        return $dom->saveXML($dom->documentElement);
    }
}
