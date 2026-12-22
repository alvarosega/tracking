<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ImageCompressionService
{
    /**
     * Guarda una imagen subida y la comprime in-place sin redimensionar ni alterar su proporción.
     * Si ocurre cualquier error durante la compresión, se conserva la imagen original sin fallar la subida.
     */
    public function storeCompressed(
        UploadedFile $photo,
        string $directory,
        string $disk = 'public',
        int $quality = 75,
        int $minBytes = 204800
    ): string {
        $photoPath = (string) $photo->store($directory, $disk);

        try {
            $absolutePath = Storage::disk($disk)->path($photoPath);
            $this->compressFileInPlace($absolutePath, $quality, $minBytes);
        } catch (\Throwable $e) {
            Log::warning("ImageCompressionService: no se pudo comprimir {$photoPath}: " . $e->getMessage());
        }

        return $photoPath;
    }

    /**
     * Comprime una imagen existente en disco manteniendo exactamente sus dimensiones, proporción,
     * formato y nombre de archivo. Reemplaza el archivo solo si la versión comprimida es válida y más liviana.
     *
     * @return array{
     *   status: 'compressed'|'skipped_small'|'skipped_not_smaller'|'skipped_unsupported'|'error',
     *   original_bytes: int,
     *   new_bytes: int,
     *   saved_bytes: int,
     *   message?: string
     * }
     */
    public function compressFileInPlace(
        string $absolutePath,
        int $quality = 75,
        int $minBytes = 307200
    ): array {
        if (!extension_loaded('gd')) {
            return [
                'status' => 'error',
                'original_bytes' => 0,
                'new_bytes' => 0,
                'saved_bytes' => 0,
                'message' => 'La extensión PHP GD no está habilitada.',
            ];
        }

        if (!is_file($absolutePath) || !is_readable($absolutePath) || !is_writable($absolutePath)) {
            return [
                'status' => 'error',
                'original_bytes' => 0,
                'new_bytes' => 0,
                'saved_bytes' => 0,
                'message' => 'Archivo inexistente o sin permisos de lectura/escritura.',
            ];
        }

        clearstatcache(true, $absolutePath);
        $originalSize = (int) @filesize($absolutePath);

        if ($originalSize <= 0) {
            return [
                'status' => 'error',
                'original_bytes' => 0,
                'new_bytes' => 0,
                'saved_bytes' => 0,
                'message' => 'Archivo vacío o ilegible.',
            ];
        }

        if ($originalSize < $minBytes) {
            return [
                'status' => 'skipped_small',
                'original_bytes' => $originalSize,
                'new_bytes' => $originalSize,
                'saved_bytes' => 0,
            ];
        }

        $imageInfo = @getimagesize($absolutePath);
        if ($imageInfo === false || !isset($imageInfo[2])) {
            return [
                'status' => 'skipped_unsupported',
                'original_bytes' => $originalSize,
                'new_bytes' => $originalSize,
                'saved_bytes' => 0,
                'message' => 'No es una imagen válida.',
            ];
        }

        $imageType = (int) $imageInfo[2];
        $quality = max(30, min(95, $quality));

        $image = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolutePath),
            IMAGETYPE_PNG => @imagecreatefrompng($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default => null,
        };

        if ($image === null) {
            return [
                'status' => 'skipped_unsupported',
                'original_bytes' => $originalSize,
                'new_bytes' => $originalSize,
                'saved_bytes' => 0,
            ];
        }

        if ($image === false) {
            return [
                'status' => 'error',
                'original_bytes' => $originalSize,
                'new_bytes' => $originalSize,
                'saved_bytes' => 0,
                'message' => 'No se pudo decodificar la imagen con GD.',
            ];
        }

        $tmpPath = $absolutePath . '.tmp_opt_' . bin2hex(random_bytes(4));

        try {
            // Preservar la orientación visual original del JPEG antes de re-codificar
            // (GD elimina metadatos EXIF al guardar, por lo que si no se aplica la rotación EXIF,
            // una foto vertical tomada en Android aparecería girada).
            if ($imageType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($absolutePath);
                $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                $rotated = match ($orientation) {
                    3 => @imagerotate($image, 180, 0),
                    6 => @imagerotate($image, -90, 0),
                    8 => @imagerotate($image, 90, 0),
                    default => false,
                };
                if ($rotated !== false) {
                    imagedestroy($image);
                    $image = $rotated;
                }
            }

            $written = false;
            if ($imageType === IMAGETYPE_JPEG) {
                @imageinterlace($image, true);
                $written = @imagejpeg($image, $tmpPath, $quality);
            } elseif ($imageType === IMAGETYPE_PNG) {
                @imagealphablending($image, false);
                @imagesavealpha($image, true);
                $written = @imagepng($image, $tmpPath, 9);
            } elseif ($imageType === IMAGETYPE_WEBP && function_exists('imagewebp')) {
                @imagealphablending($image, false);
                @imagesavealpha($image, true);
                $written = @imagewebp($image, $tmpPath, $quality);
            }

            imagedestroy($image);
            $image = null;

            if (!$written || !is_file($tmpPath)) {
                @unlink($tmpPath);
                return [
                    'status' => 'error',
                    'original_bytes' => $originalSize,
                    'new_bytes' => $originalSize,
                    'saved_bytes' => 0,
                    'message' => 'No se pudo escribir el archivo temporal comprimido.',
                ];
            }

            clearstatcache(true, $tmpPath);
            $newSize = (int) @filesize($tmpPath);
            $validCheck = $newSize > 0 && @getimagesize($tmpPath) !== false;

            if (!$validCheck) {
                @unlink($tmpPath);
                return [
                    'status' => 'error',
                    'original_bytes' => $originalSize,
                    'new_bytes' => $originalSize,
                    'saved_bytes' => 0,
                    'message' => 'El archivo comprimido no pasó la validación de integridad.',
                ];
            }

            // Solo reemplazar si realmente redujo el peso
            if ($newSize >= $originalSize) {
                @unlink($tmpPath);
                return [
                    'status' => 'skipped_not_smaller',
                    'original_bytes' => $originalSize,
                    'new_bytes' => $originalSize,
                    'saved_bytes' => 0,
                ];
            }

            if (!@rename($tmpPath, $absolutePath)) {
                if (!@copy($tmpPath, $absolutePath)) {
                    @unlink($tmpPath);
                    return [
                        'status' => 'error',
                        'original_bytes' => $originalSize,
                        'new_bytes' => $originalSize,
                        'saved_bytes' => 0,
                        'message' => 'No se pudo reemplazar el archivo original.',
                    ];
                }
                @unlink($tmpPath);
            }

            return [
                'status' => 'compressed',
                'original_bytes' => $originalSize,
                'new_bytes' => $newSize,
                'saved_bytes' => $originalSize - $newSize,
            ];
        } catch (\Throwable $e) {
            if ($image !== null) {
                @imagedestroy($image);
            }
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }

            return [
                'status' => 'error',
                'original_bytes' => $originalSize,
                'new_bytes' => $originalSize,
                'saved_bytes' => 0,
                'message' => $e->getMessage(),
            ];
        }
    }
}
