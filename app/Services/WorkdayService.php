<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RouteSchedule;
use App\Models\User;
use Carbon\Carbon;

class WorkdayService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Resuelve el nombre de la ruta comercial del usuario (priorizando la columna ruta).
     */
    public function resolveUserRoute(User $user): string
    {
        return trim((string) ($user->ruta ?: $user->username));
    }

    /**
     * Obtiene el horario configurado en route_schedules para una ruta y fecha.
     */
    public function getScheduleForRoute(string $route, ?Carbon $dateTime = null): object
    {
        $now = $dateTime ? $dateTime->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE);
        $dayOfWeek = $now->dayOfWeekIso;
        $cleanRoute = trim($route);

        $dbSchedule = null;
        if ($cleanRoute !== '') {
            $dbSchedule = RouteSchedule::whereRaw('TRIM(UPPER(route)) = ?', [strtoupper($cleanRoute)])
                ->where('day_of_week', $dayOfWeek)
                ->first();
        }

        if ($dbSchedule) {
            $isWorkingDay = (bool) $dbSchedule->is_working_day;
            return (object) [
                'is_working_day' => $isWorkingDay,
                'start_time' => $dbSchedule->start_time,
                'end_time' => $dbSchedule->end_time,
                'limit_time' => $isWorkingDay
                    ? Carbon::parse($now->toDateString() . ' ' . $dbSchedule->end_time, self::TIMEZONE)
                    : null,
            ];
        }

        // Fallback si la ruta no tiene horario configurado en route_schedules
        $isSaturday = ($dayOfWeek === 6);
        $isSunday = ($dayOfWeek === 7);
        $endTime = $isSaturday ? '15:00:00' : '19:00:00';

        return (object) [
            'is_working_day' => !$isSunday,
            'start_time' => '07:20:00',
            'end_time' => $endTime,
            'limit_time' => $isSunday ? null : Carbon::parse($now->toDateString() . ' ' . $endTime, self::TIMEZONE),
        ];
    }

    /**
     * Valida si el momento actual está dentro del horario laboral configurado para la ruta.
     */
    public function isWithinLegalSchedule(string $route, ?Carbon $dateTime = null): bool
    {
        $now = $dateTime ? $dateTime->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE);
        $schedule = $this->getScheduleForRoute($route, $now);

        if (!$schedule->is_working_day) {
            return false;
        }

        $timeStr = $now->format('H:i:s');
        return ($timeStr >= $schedule->start_time && $timeStr <= $schedule->end_time);
    }

    /**
     * Evalúa automáticamente el estado operativo del usuario únicamente en base a su horario configurado.
     *
     * @return array<string, mixed>
     */
    public function getScheduleStatus(User $user, ?Carbon $dateTime = null): array
    {
        $now = $dateTime ? $dateTime->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE);
        $route = $this->resolveUserRoute($user);
        $schedule = $this->getScheduleForRoute($route, $now);

        $timeStr = $now->format('H:i:s');
        $isWithinSchedule = $schedule->is_working_day
            && ($timeStr >= $schedule->start_time && $timeStr <= $schedule->end_time);

        return [
            'is_active' => $isWithinSchedule,
            'status' => $isWithinSchedule ? 'OPEN' : 'CLOSED',
            'action' => $isWithinSchedule ? 'KEEP_TRACKING' : 'STOP_TRACKING',
            'work_date' => $now->toDateString(),
            'server_time' => $now->format('H:i:s'),
            'route' => $route,
            'is_working_day' => (bool) $schedule->is_working_day,
            'start_time' => $schedule->is_working_day ? (string) $schedule->start_time : null,
            'end_time' => $schedule->is_working_day ? (string) $schedule->end_time : null,
            'limit_time' => $schedule->limit_time ? $schedule->limit_time->format('H:i:s') : null,
            'within_schedule' => $isWithinSchedule,
        ];
    }
}
