<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ImageCompressionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class CompressVisitasPhotosCommand extends Command
{
    protected $signature = 'visitas:comprimir-fotos
        {--dir=visitas : Carpeta en storage/app/public (visitas, saneamiento o all)}
        {--quality=75 : Calidad de compresión JPEG/WebP (30-95, por defecto 75)}
        {--min-kb=300 : Comprimir solo imágenes mayores a este tamaño en KB (por defecto 300)}
        {--limit=0 : Límite de archivos a procesar en esta ejecución (0 = todos)}
        {--dry-run : Simular sin modificar ningún archivo}';

    protected $description = 'Comprime in-place las fotos pesadas de visitas/saneamiento sin redimensionar ni cambiar nombres de archivo';

    public function handle(ImageCompressionService $compressionService): int
    {
        if (!extension_loaded('gd')) {
            $this->error('La extensión PHP GD no está habilitada en este entorno.');
            return self::FAILURE;
        }

        // Asegurar memoria suficiente para decodificar fotos grandes de 5-10 MB sin error de RAM
        @ini_set('memory_limit', '512M');

        $dirOption = strtolower(trim((string) $this->option('dir')));
        $quality = max(30, min(95, (int) $this->option('quality')));
        $minKb = max(10, (int) $this->option('min-kb'));
        $minBytes = $minKb * 1024;
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $targetDirs = match ($dirOption) {
            'all' => ['visitas', 'saneamiento'],
            default => [$dirOption],
        };

        $files = [];
        foreach ($targetDirs as $subDir) {
            $basePath = Storage::disk('public')->path($subDir);
            if (!is_dir($basePath)) {
                $this->warn("Carpeta no encontrada (se omite): {$basePath}");
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($basePath, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            /** @var SplFileInfo $fileInfo */
            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $ext = strtolower($fileInfo->getExtension());
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    continue;
                }
                $files[] = $fileInfo->getPathname();
            }
        }

        $totalScanned = count($files);
        if ($totalScanned === 0) {
            $this->info('No se encontraron imágenes para procesar.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Carpetas: %s | Imágenes encontradas: %d | Calidad: %d | Umbral: >= %d KB | Modo: %s',
            implode(', ', $targetDirs),
            $totalScanned,
            $quality,
            $minKb,
            $dryRun ? 'SIMULACION (--dry-run)' : 'COMPRESION REAL (sin redimensionar)'
        ));

        if ($dryRun) {
            $candidates = 0;
            $candidatesBytes = 0;
            $totalBytes = 0;
            $maxBytes = 0;

            foreach ($files as $path) {
                $size = (int) @filesize($path);
                $totalBytes += $size;
                if ($size > $maxBytes) {
                    $maxBytes = $size;
                }
                if ($size >= $minBytes) {
                    $candidates++;
                    $candidatesBytes += $size;
                }
            }

            $this->newLine();
            $this->table(
                ['Métrica (Simulación)', 'Valor'],
                [
                    ['Total imágenes escaneadas', (string) $totalScanned],
                    ["Imágenes >= {$minKb} KB (a comprimir)", (string) $candidates],
                    ['Peso total actual', $this->formatMb($totalBytes)],
                    ["Peso de imágenes >= {$minKb} KB", $this->formatMb($candidatesBytes)],
                    ['Imagen más pesada', $this->formatMb($maxBytes)],
                ]
            );
            $this->info('No se modificó ningún archivo. Ejecuta sin --dry-run para aplicar la compresión.');
            return self::SUCCESS;
        }

        $toProcess = $limit > 0 ? array_slice($files, 0, $limit) : $files;
        $bar = $this->output->createProgressBar(count($toProcess));
        $bar->start();

        $compressed = 0;
        $skippedSmall = 0;
        $skippedNotSmaller = 0;
        $skippedUnsupported = 0;
        $errors = 0;
        $bytesBefore = 0;
        $bytesAfter = 0;

        foreach ($toProcess as $path) {
            $result = $compressionService->compressFileInPlace($path, $quality, $minBytes);
            $bytesBefore += $result['original_bytes'];
            $bytesAfter += $result['new_bytes'];

            match ($result['status']) {
                'compressed' => $compressed++,
                'skipped_small' => $skippedSmall++,
                'skipped_not_smaller' => $skippedNotSmaller++,
                'skipped_unsupported' => $skippedUnsupported++,
                default => $errors++,
            };

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $savedBytes = max(0, $bytesBefore - $bytesAfter);
        $pctSaved = $bytesBefore > 0 ? round(($savedBytes / $bytesBefore) * 100, 1) : 0.0;

        $this->table(
            ['Resultado', 'Valor'],
            [
                ['Procesadas', (string) count($toProcess)],
                ['Comprimidas con éxito', (string) $compressed],
                ["Omitidas (< {$minKb} KB)", (string) $skippedSmall],
                ['Omitidas (no redujo tamaño)', (string) $skippedNotSmaller],
                ['Omitidas (formato no soportado)', (string) $skippedUnsupported],
                ['Errores (original intacto)', (string) $errors],
                ['Peso antes', $this->formatMb($bytesBefore)],
                ['Peso después', $this->formatMb($bytesAfter)],
                ['Espacio ahorrado', sprintf('%s (%s%%)', $this->formatMb($savedBytes), $pctSaved)],
            ]
        );

        return self::SUCCESS;
    }

    private function formatMb(int $bytes): string
    {
        return number_format($bytes / 1048576, 2, '.', ' ') . ' MB';
    }
}
