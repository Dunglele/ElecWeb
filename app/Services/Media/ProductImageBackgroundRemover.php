<?php

namespace App\Services\Media;

use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use RuntimeException;

/**
 * Automatically removes uniform/studio backgrounds from product photos
 * using border-connected floodfill + soft edge defringing and outputs
 * a clean, trimmed, padded RGBA PNG binary.
 */
class ProductImageBackgroundRemover
{
    /**
     * Process raw image bytes (JPG, PNG, WebP, AVIF, etc.) into a background-removed RGBA PNG.
     *
     * @return array{
     *   binary: string,
     *   width: int,
     *   height: int,
     *   bytes: int,
     *   format: string,
     *   mime_type: string,
     *   sha256: string,
     *   background_removed: bool,
     *   transparent_ratio: float
     * }
     */
    public function processToTransparentPng(
        string $rawBinary,
        ?bool $removeBackground = null,
        ?int $maxDimension = null,
        ?float $fuzzPercent = null
    ): array {
        if ($rawBinary === '') {
            throw new InvalidArgumentException('Dữ liệu ảnh đầu vào rỗng.');
        }

        $shouldRemoveBg = $removeBackground ?? (bool) config('media.product_images.auto_remove_background', true);
        $maxDim = max(64, $maxDimension ?? (int) config('media.product_images.max_dimension', 800));
        $fuzz = max(2.0, min(35.0, $fuzzPercent ?? (float) config('media.product_images.bg_fuzz_percent', 11.0)));
        $paddingRatio = max(0.0, min(0.25, (float) config('media.product_images.padding_ratio', 0.06)));

        if (extension_loaded('gd')) {
            return $this->processWithGd($rawBinary, $shouldRemoveBg, $maxDim, $fuzz, $paddingRatio);
        }

        if (extension_loaded('imagick')) {
            return $this->processWithImagick($rawBinary, $shouldRemoveBg, $maxDim, $fuzz, $paddingRatio);
        }

        throw new RuntimeException('Máy chủ cần extension PHP GD hoặc Imagick để xử lý tách nền ảnh PNG.');
    }

    /**
     * Deterministic, high-precision border-connected BFS floodfill + soft alpha feathering + color decontamination in GD.
     * Falls back to Imagick decoding first if the source format is WebP/AVIF/unsupported by GD.
     *
     * @return array{
     *   binary: string,
     *   width: int,
     *   height: int,
     *   bytes: int,
     *   format: string,
     *   mime_type: string,
     *   sha256: string,
     *   background_removed: bool,
     *   transparent_ratio: float
     * }
     */
    private function processWithGd(
        string $rawBinary,
        bool $shouldRemoveBg,
        int $maxDim,
        float $fuzzPercent,
        float $paddingRatio
    ): array {
        $src = @imagecreatefromstring($rawBinary);

        if ($src === false && extension_loaded('imagick')) {
            // Decode AVIF/HEIC/complex WebP via Imagick into raw PNG for GD pixel processing
            try {
                $im = new Imagick;
                $im->readImageBlob($rawBinary);
                $im->setIteratorIndex(0);
                $im->autoOrient();
                $im->setImageFormat('png32');
                $converted = $im->getImageBlob();
                $im->clear();
                $im->destroy();
                $src = @imagecreatefromstring($converted);
            } catch (\Throwable) {
                $src = false;
            }
        }

        if ($src === false) {
            throw new InvalidArgumentException('Không thể giải mã tệp ảnh đầu vào.');
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        if ($origW < 16 || $origH < 16) {
            throw new InvalidArgumentException('Kích thước ảnh quá nhỏ để xử lý.');
        }

        // Work at a reasonable resolution (up to max(1000, maxDim)) for fast & clean edge matting
        $workMax = max(1000, $maxDim);
        if ($origW > $workMax || $origH > $workMax) {
            $scale = min($workMax / $origW, $workMax / $origH);
            $w = max(16, (int) round($origW * $scale));
            $h = max(16, (int) round($origH * $scale));
            $resized = imagecreatetruecolor($w, $h);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $trans = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefill($resized, 0, 0, $trans);
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);
            $src = $resized;
        } else {
            // Ensure truecolor + alpha
            $w = $origW;
            $h = $origH;
            if (! imageistruecolor($src)) {
                $tc = imagecreatetruecolor($w, $h);
                imagealphablending($tc, false);
                imagesavealpha($tc, true);
                $trans = imagecolorallocatealpha($tc, 0, 0, 0, 127);
                imagefill($tc, 0, 0, $trans);
                imagecopyresampled($tc, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);
                $src = $tc;
            }
        }

        imagealphablending($src, false);
        imagesavealpha($src, true);

        // 1. Inspect border pixels to check if image already has a transparent background
        $borderTotal = 0;
        $borderTransparent = 0;
        $borderSamples = [];

        $samplePixel = static function (\GdImage $img, int $x, int $y) use (&$borderTotal, &$borderTransparent, &$borderSamples): void {
            $rgba = imagecolorat($img, $x, $y);
            $a = ($rgba >> 24) & 0x7F; // 0 = opaque, 127 = fully transparent
            $r = ($rgba >> 16) & 0xFF;
            $g = ($rgba >> 8) & 0xFF;
            $b = $rgba & 0xFF;
            $borderTotal++;
            if ($a >= 100) {
                $borderTransparent++;
            } else {
                $borderSamples[] = [$r, $g, $b];
            }
        };

        $stepX = max(1, (int) floor($w / 60));
        $stepY = max(1, (int) floor($h / 60));
        for ($x = 0; $x < $w; $x += $stepX) {
            $samplePixel($src, $x, 0);
            $samplePixel($src, $x, $h - 1);
        }
        for ($y = 0; $y < $h; $y += $stepY) {
            $samplePixel($src, 0, $y);
            $samplePixel($src, $w - 1, $y);
        }

        $cornersTransparent = 0;
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$cx, $cy]) {
            if (((imagecolorat($src, $cx, $cy) >> 24) & 0x7F) >= 100) {
                $cornersTransparent++;
            }
        }

        $alreadyTransparent = $cornersTransparent >= 3
            || ($borderTotal > 0 && ($borderTransparent / $borderTotal) >= 0.30);
        $bgRemoved = $alreadyTransparent;

        if ($shouldRemoveBg && ! $alreadyTransparent && count($borderSamples) > 0) {
            // Find dominant background color from border using median of quantized clusters
            [$bgR, $bgG, $bgB] = $this->estimateDominantBackgroundColor($borderSamples);

            // Distance thresholds in RGB space (max Euclidean distance = sqrt(3*255^2) ≈ 441.67)
            $hardDist = ($fuzzPercent / 100.0) * 441.67;
            $softDist = min(130.0, $hardDist * 1.75);
            $hardDistSq = $hardDist * $hardDist;
            $softDistSq = $softDist * $softDist;

            // Border-connected BFS floodfill to mark background pixels
            $totalPixels = $w * $h;
            $visited = str_repeat("\0", $totalPixels);
            $isBg = str_repeat("\0", $totalPixels);
            $queue = new \SplQueue;

            $tryEnqueue = static function (int $x, int $y) use (
                $src, $w, $bgR, $bgG, $bgB, $hardDistSq, &$visited, &$isBg, $queue
            ): void {
                $idx = $y * $w + $x;
                if ($visited[$idx] !== "\0") {
                    return;
                }
                $visited[$idx] = "\1";

                $rgba = imagecolorat($src, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                if ($a >= 110) {
                    $isBg[$idx] = "\1";
                    $queue->enqueue($idx);

                    return;
                }

                $dr = (($rgba >> 16) & 0xFF) - $bgR;
                $dg = (($rgba >> 8) & 0xFF) - $bgG;
                $db = ($rgba & 0xFF) - $bgB;
                if (($dr * $dr + $dg * $dg + $db * $db) <= $hardDistSq) {
                    $isBg[$idx] = "\1";
                    $queue->enqueue($idx);
                }
            };

            // Seed BFS from all 4 borders
            for ($x = 0; $x < $w; $x++) {
                $tryEnqueue($x, 0);
                $tryEnqueue($x, $h - 1);
            }
            for ($y = 1; $y < $h - 1; $y++) {
                $tryEnqueue(0, $y);
                $tryEnqueue($w - 1, $y);
            }

            $bgPixelCount = 0;
            while (! $queue->isEmpty()) {
                $idx = (int) $queue->dequeue();
                $bgPixelCount++;
                $cx = $idx % $w;
                $cy = intdiv($idx, $w);

                if ($cx > 0) {
                    $tryEnqueue($cx - 1, $cy);
                }
                if ($cx + 1 < $w) {
                    $tryEnqueue($cx + 1, $cy);
                }
                if ($cy > 0) {
                    $tryEnqueue($cx, $cy - 1);
                }
                if ($cy + 1 < $h) {
                    $tryEnqueue($cx, $cy + 1);
                }
            }

            // Safety guard: only apply mask if it didn't wipe > 96% of the image (which would indicate solid-color image)
            $bgRatio = $bgPixelCount / max(1, $totalPixels);
            if ($bgPixelCount > 0 && $bgRatio < 0.96) {
                $transColor = imagecolorallocatealpha($src, 0, 0, 0, 127);

                // Pass 1: make all BFS-confirmed background pixels fully transparent
                for ($y = 0; $y < $h; $y++) {
                    $rowOff = $y * $w;
                    for ($x = 0; $x < $w; $x++) {
                        if ($isBg[$rowOff + $x] === "\1") {
                            imagesetpixel($src, $x, $y, $transColor);
                        }
                    }
                }

                // Pass 2: 2-pixel soft edge feathering & background color decontamination on boundary pixels
                for ($y = 0; $y < $h; $y++) {
                    $rowOff = $y * $w;
                    for ($x = 0; $x < $w; $x++) {
                        $idx = $rowOff + $x;
                        if ($isBg[$idx] === "\1") {
                            continue;
                        }

                        // Check if adjacent to a background pixel (within 1-2 px)
                        $nearBg = false;
                        for ($dy = -1; $dy <= 1 && ! $nearBg; $dy++) {
                            $ny = $y + $dy;
                            if ($ny < 0 || $ny >= $h) {
                                continue;
                            }
                            $nRow = $ny * $w;
                            for ($dx = -1; $dx <= 1; $dx++) {
                                $nx = $x + $dx;
                                if ($nx < 0 || $nx >= $w) {
                                    continue;
                                }
                                if ($isBg[$nRow + $nx] === "\1") {
                                    $nearBg = true;
                                    break;
                                }
                            }
                        }

                        if (! $nearBg) {
                            continue;
                        }

                        $rgba = imagecolorat($src, $x, $y);
                        $r = ($rgba >> 16) & 0xFF;
                        $g = ($rgba >> 8) & 0xFF;
                        $b = $rgba & 0xFF;
                        $dr = $r - $bgR;
                        $dg = $g - $bgG;
                        $db = $b - $bgB;
                        $distSq = $dr * $dr + $dg * $dg + $db * $db;

                        if ($distSq <= $softDistSq) {
                            $dist = sqrt((float) $distSq);
                            $denom = max(1.0, $softDist - $hardDist);
                            $opacity = max(0.0, min(1.0, ($dist - $hardDist * 0.75) / $denom));
                            $gdAlpha = (int) round((1.0 - $opacity) * 127.0);

                            // Slight color decontamination to remove white/gray fringe
                            if ($opacity > 0.08 && $opacity < 0.95) {
                                $inv = 1.0 / $opacity;
                                $newR = max(0, min(255, (int) round(($r - (1.0 - $opacity) * $bgR) * $inv)));
                                $newG = max(0, min(255, (int) round(($g - (1.0 - $opacity) * $bgG) * $inv)));
                                $newB = max(0, min(255, (int) round(($b - (1.0 - $opacity) * $bgB) * $inv)));
                            } else {
                                $newR = $r;
                                $newG = $g;
                                $newB = $b;
                            }

                            $col = imagecolorallocatealpha($src, $newR, $newG, $newB, max(0, min(127, $gdAlpha)));
                            imagesetpixel($src, $x, $y, $col);
                        }
                    }
                }

                $bgRemoved = true;
            }
        }

        // 2. Find tight bounding box of non-transparent foreground pixels
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $a = (imagecolorat($src, $x, $y) >> 24) & 0x7F;
                if ($a < 120) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        if ($maxX < $minX || $maxY < $minY) {
            // Fallback: keep full image if bounding box somehow empty
            $minX = 0;
            $minY = 0;
            $maxX = $w - 1;
            $maxY = $h - 1;
        }

        $cropW = $maxX - $minX + 1;
        $cropH = $maxY - $minY + 1;

        // 3. Resize foreground to fit nicely inside maxDim with clean transparent padding
        $padPx = (int) round(max($cropW, $cropH) * $paddingRatio);
        $paddedW = $cropW + $padPx * 2;
        $paddedH = $cropH + $padPx * 2;

        $finalScale = min(1.0, $maxDim / max($paddedW, $paddedH));
        $finalW = max(32, (int) round($paddedW * $finalScale));
        $finalH = max(32, (int) round($paddedH * $finalScale));
        $dstW = max(1, (int) round($cropW * $finalScale));
        $dstH = max(1, (int) round($cropH * $finalScale));
        $dstX = (int) floor(($finalW - $dstW) / 2);
        $dstY = (int) floor(($finalH - $dstH) / 2);

        $out = imagecreatetruecolor($finalW, $finalH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefill($out, 0, 0, $clear);

        imagecopyresampled($out, $src, $dstX, $dstY, $minX, $minY, $dstW, $dstH, $cropW, $cropH);
        unset($src);

        // Compute final transparency ratio
        $transparentPixels = 0;
        $totalOut = $finalW * $finalH;
        for ($y = 0; $y < $finalH; $y++) {
            for ($x = 0; $x < $finalW; $x++) {
                if (((imagecolorat($out, $x, $y) >> 24) & 0x7F) >= 115) {
                    $transparentPixels++;
                }
            }
        }
        $transparentRatio = round($transparentPixels / max(1, $totalOut), 4);

        ob_start();
        imagepng($out, null, 7);
        $pngBinary = (string) ob_get_clean();
        unset($out);

        if ($pngBinary === '' || ! str_starts_with($pngBinary, "\x89PNG\r\n\x1A\n")) {
            throw new RuntimeException('Không thể xuất dữ liệu ảnh PNG hợp lệ.');
        }

        return [
            'binary' => $pngBinary,
            'width' => $finalW,
            'height' => $finalH,
            'bytes' => strlen($pngBinary),
            'format' => 'png',
            'mime_type' => 'image/png',
            'sha256' => hash('sha256', $pngBinary),
            'background_removed' => $bgRemoved,
            'transparent_ratio' => $transparentRatio,
        ];
    }

    /**
     * Imagick fallback when GD is unavailable.
     *
     * @return array{
     *   binary: string,
     *   width: int,
     *   height: int,
     *   bytes: int,
     *   format: string,
     *   mime_type: string,
     *   sha256: string,
     *   background_removed: bool,
     *   transparent_ratio: float
     * }
     */
    private function processWithImagick(
        string $rawBinary,
        bool $shouldRemoveBg,
        int $maxDim,
        float $fuzzPercent,
        float $paddingRatio
    ): array {
        $im = new Imagick;
        $im->readImageBlob($rawBinary);
        $im->setIteratorIndex(0);
        $im->autoOrient();
        $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);

        $bgRemoved = false;
        if ($shouldRemoveBg) {
            $corner = $im->getImagePixelColor(0, 0);
            $rgba = $corner->getColor(2);
            if (($rgba['a'] ?? 1.0) > 0.5) {
                $im->borderImage($corner, 1, 1);
                $quantum = Imagick::getQuantum();
                $fuzz = ($fuzzPercent / 100.0) * $quantum;
                $im->floodFillPaintImage(
                    new ImagickPixel('transparent'),
                    $fuzz,
                    $corner,
                    0,
                    0,
                    false
                );
                $im->shaveImage(1, 1);
                $bgRemoved = true;
            }
        }

        $im->trimImage(0);
        $im->setImagePage(0, 0, 0, 0);

        $w = max(1, $im->getImageWidth());
        $h = max(1, $im->getImageHeight());
        $pad = (int) round(max($w, $h) * $paddingRatio);
        $im->borderImage(new ImagickPixel('transparent'), $pad, $pad);
        $im->setImagePage(0, 0, 0, 0);

        if ($im->getImageWidth() > $maxDim || $im->getImageHeight() > $maxDim) {
            $im->resizeImage($maxDim, $maxDim, Imagick::FILTER_LANCZOS, 1, true);
        }

        $im->setImageFormat('png32');
        $pngBinary = $im->getImageBlob();
        $finalW = $im->getImageWidth();
        $finalH = $im->getImageHeight();
        $im->clear();
        $im->destroy();

        return [
            'binary' => $pngBinary,
            'width' => $finalW,
            'height' => $finalH,
            'bytes' => strlen($pngBinary),
            'format' => 'png',
            'mime_type' => 'image/png',
            'sha256' => hash('sha256', $pngBinary),
            'background_removed' => $bgRemoved,
            'transparent_ratio' => 0.0,
        ];
    }

    /**
     * Estimate dominant background RGB color from border pixel samples using 16-level bucket clustering.
     *
     * @param  list<array{0: int, 1: int, 2: int}>  $samples
     * @return array{0: int, 1: int, 2: int}
     */
    private function estimateDominantBackgroundColor(array $samples): array
    {
        $buckets = [];
        foreach ($samples as [$r, $g, $b]) {
            $key = ($r >> 4).':'.($g >> 4).':'.($b >> 4);
            if (! isset($buckets[$key])) {
                $buckets[$key] = ['count' => 0, 'r' => 0, 'g' => 0, 'b' => 0];
            }
            $buckets[$key]['count']++;
            $buckets[$key]['r'] += $r;
            $buckets[$key]['g'] += $g;
            $buckets[$key]['b'] += $b;
        }

        $best = null;
        foreach ($buckets as $bucket) {
            if ($best === null || $bucket['count'] > $best['count']) {
                $best = $bucket;
            }
        }

        if ($best === null || $best['count'] === 0) {
            return [255, 255, 255];
        }

        return [
            (int) round($best['r'] / $best['count']),
            (int) round($best['g'] / $best['count']),
            (int) round($best['b'] / $best['count']),
        ];
    }
}
