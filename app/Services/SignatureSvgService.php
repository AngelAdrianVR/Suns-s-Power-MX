<?php

namespace App\Services;

/**
 * Convierte firmas PNG (RGBA/RGB/escala de grises) a SVG inline.
 * Se usa como respaldo para incrustar firmas en PDFs cuando PHP no tiene GD
 * (DomPDF requiere GD para imágenes PNG).
 */
class SignatureSvgService
{
    public static function fromPng(?string $path): ?string
    {
        if (! $path || ! is_file($path)) {
            return null;
        }

        try {
            $data = file_get_contents($path);
            if ($data === false || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
                return null;
            }

            $offset = 8;
            $length = strlen($data);
            $width = $height = $bitDepth = $colorType = $interlace = null;
            $idat = '';
            $palette = [];

            while ($offset + 8 <= $length) {
                $chunkLength = unpack('N', substr($data, $offset, 4))[1];
                $chunkType = substr($data, $offset + 4, 4);
                $chunkData = substr($data, $offset + 8, $chunkLength);
                $offset += 12 + $chunkLength;

                if ($chunkType === 'IHDR') {
                    $header = unpack(
                        'Nwidth/Nheight/Cbit/Ccolor/Ccomp/Cfilter/Cinterlace',
                        $chunkData
                    );
                    $width = $header['width'];
                    $height = $header['height'];
                    $bitDepth = $header['bit'];
                    $colorType = $header['color'];
                    $interlace = $header['interlace'];
                } elseif ($chunkType === 'PLTE') {
                    $palette = array_values(unpack('C*', $chunkData));
                } elseif ($chunkType === 'IDAT') {
                    $idat .= $chunkData;
                } elseif ($chunkType === 'IEND') {
                    break;
                }
            }

            if (! $width || ! $height || $bitDepth !== 8 || $interlace !== 0) {
                return null;
            }

            $channelsByType = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4];
            if (! isset($channelsByType[$colorType])) {
                return null;
            }

            $channels = $channelsByType[$colorType];
            $raw = zlib_decode($idat);
            if ($raw === false) {
                return null;
            }

            $stride = $width * $channels;
            $prevRow = array_fill(0, $stride, 0);
            $pos = 0;
            $segments = [];

            for ($y = 0; $y < $height; $y++) {
                if ($pos >= strlen($raw)) {
                    break;
                }

                $filter = ord($raw[$pos++]);
                $rowBytes = array_values(unpack('C*', substr($raw, $pos, $stride)));
                $pos += $stride;

                if (count($rowBytes) < $stride) {
                    $rowBytes = array_pad($rowBytes, $stride, 0);
                }

                for ($i = 0; $i < $stride; $i++) {
                    $left = $i >= $channels ? $rowBytes[$i - $channels] : 0;
                    $up = $prevRow[$i];
                    $upLeft = $i >= $channels ? $prevRow[$i - $channels] : 0;

                    $value = match ($filter) {
                        0 => $rowBytes[$i],
                        1 => ($rowBytes[$i] + $left) & 0xFF,
                        2 => ($rowBytes[$i] + $up) & 0xFF,
                        3 => ($rowBytes[$i] + intdiv($left + $up, 2)) & 0xFF,
                        4 => ($rowBytes[$i] + self::paeth($left, $up, $upLeft)) & 0xFF,
                        default => null,
                    };

                    if ($value === null) {
                        return null;
                    }

                    $rowBytes[$i] = $value;
                }

                $start = null;
                for ($x = 0; $x < $width; $x++) {
                    $index = $x * $channels;
                    $isStroke = self::isInkPixel($rowBytes, $index, $channels, $colorType, $palette);

                    if ($isStroke && $start === null) {
                        $start = $x;
                    } elseif (! $isStroke && $start !== null) {
                        $run = $x - $start;
                        $segments[] = "M{$start} {$y}h{$run}v1h-{$run}z";
                        $start = null;
                    }
                }

                if ($start !== null) {
                    $run = $width - $start;
                    $segments[] = "M{$start} {$y}h{$run}v1h-{$run}z";
                }

                $prevRow = $rowBytes;
            }

            if (empty($segments)) {
                return null;
            }

            $pathData = implode('', $segments);

            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' '.$height.'" width="'.$width.'" height="'.$height.'">'
                .'<path d="'.$pathData.'" fill="#111827" /></svg>';
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function isInkPixel(array $row, int $index, int $channels, int $colorType, array $palette): bool
    {
        if ($colorType === 6) {
            $alpha = $row[$index + 3] ?? 0;
            if ($alpha < 80) {
                return false;
            }
            $r = $row[$index] ?? 0;
            $g = $row[$index + 1] ?? 0;
            $b = $row[$index + 2] ?? 0;

            return ($r + $g + $b) < 560;
        }

        if ($colorType === 4) {
            $alpha = $row[$index + 1] ?? 0;
            if ($alpha < 80) {
                return false;
            }
            $gray = $row[$index] ?? 0;

            return $gray < 186;
        }

        if ($colorType === 2) {
            $r = $row[$index] ?? 0;
            $g = $row[$index + 1] ?? 0;
            $b = $row[$index + 2] ?? 0;

            return ($r + $g + $b) < 560;
        }

        if ($colorType === 0) {
            return ($row[$index] ?? 255) < 186;
        }

        if ($colorType === 3) {
            $paletteIndex = $row[$index] ?? 0;
            $p = $paletteIndex * 3;
            $r = $palette[$p] ?? 255;
            $g = $palette[$p + 1] ?? 255;
            $b = $palette[$p + 2] ?? 255;

            return ($r + $g + $b) < 560;
        }

        return false;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        if ($pa <= $pb && $pa <= $pc) {
            return $a;
        }

        return $pb <= $pc ? $b : $c;
    }
}
