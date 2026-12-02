<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Saneamiento;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SaveRuteoCronologicoAction
{
    /**
     * Guarda la secuencia cronológica (1..N) de clientes para una ruta y día
     * en la tabla pan_ruteo_cronologico, reemplazando el orden previo del día.
     *
     * @param array<int, array{cliente_id: int, orden: int}> $secuencia
     * @return array{guardados: int, ruta: string, dia: string}
     */
    public function execute(string $ruta, string $dia, array $secuencia): array
    {
        $rutaClean = strtoupper(trim($ruta));
        $diaNormKey = $this->normalizarDiaKey($dia);
        $diaDb = strtolower($diaNormKey);
        $diaVariantes = $this->variantesDia($diaNormKey);

        $this->asegurarTablaExiste();

        $rows = [];
        $vistos = [];
        $ordenSeq = 1;

        foreach ($secuencia as $item) {
            $cid = (int) ($item['cliente_id'] ?? 0);
            $orden = (int) ($item['orden'] ?? $ordenSeq);
            if ($cid <= 0 || isset($vistos[$cid])) {
                continue;
            }
            $vistos[$cid] = true;
            $rows[] = [
                'ruta' => $rutaClean,
                'dia_norm' => $diaDb,
                'cliente_id' => $cid,
                'orden_visita' => $orden > 0 ? $orden : $ordenSeq,
                'actualizado_en' => now(),
            ];
            $ordenSeq++;
        }

        $conn = DB::connection('supervisor');
        $diaLowerVariantes = array_map('strtolower', $diaVariantes);

        $conn->transaction(function () use ($conn, $rutaClean, $diaVariantes, $diaLowerVariantes, $rows): void {
            $conn->table('pan_ruteo_cronologico')
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$rutaClean])
                ->where(function ($q) use ($diaVariantes, $diaLowerVariantes) {
                    $q->whereIn(DB::raw('TRIM(UPPER(dia_norm))'), $diaVariantes)
                      ->orWhereIn(DB::raw('TRIM(LOWER(dia_norm))'), $diaLowerVariantes);
                })
                ->delete();

            if (!empty($rows)) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    $conn->table('pan_ruteo_cronologico')->insert($chunk);
                }
            }
        });

        return [
            'guardados' => count($rows),
            'ruta' => $rutaClean,
            'dia' => $diaNormKey,
        ];
    }

    private function asegurarTablaExiste(): void
    {
        try {
            if (!Schema::connection('supervisor')->hasTable('pan_ruteo_cronologico')) {
                DB::connection('supervisor')->statement("
                    CREATE TABLE IF NOT EXISTS pan_ruteo_cronologico (
                        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        ruta VARCHAR(100) NOT NULL,
                        dia_norm VARCHAR(50) NOT NULL,
                        cliente_id BIGINT NOT NULL,
                        orden_visita INT NOT NULL,
                        actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_ruta_dia_cliente (ruta, dia_norm, cliente_id),
                        KEY idx_cronologico_consulta (ruta, dia_norm, orden_visita)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        } catch (\Throwable) {
            // Silencioso si ya existe
        }
    }

    private function normalizarDiaKey(string $dia): string
    {
        $clean = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U'],
            trim($dia)
        );
        return strtoupper($clean);
    }

    /**
     * @return array<int, string>
     */
    private function variantesDia(string $diaKey): array
    {
        $vars = [$diaKey];
        if ($diaKey === 'MIERCOLES') {
            $vars[] = 'MIÉRCOLES';
        } elseif ($diaKey === 'SABADO') {
            $vars[] = 'SÁBADO';
        }
        return array_values(array_unique($vars));
    }
}
