<?php

namespace App\Infrastructure\IoT\DTOs;

use App\Domain\Devices\Enums\ChargingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

readonly class NormalizedTelemetry
{
    public function __construct(
        public string $voltage,
        public string $current,
        public string $powerKw,
        public string $energyKwh,
        public int $durationSeconds,
        public ?string $temperatureC,
        public ChargingStatus $chargingStatus,
        public CarbonImmutable $recordedAt,
        public array $rawPayload,
    ) {}

    /**
     * Assert telemetry is not stale and values are within safe operating ranges.
     *
     * @throws ValidationException
     */
    public function validate(): void
    {
        $maxStale = (int) config('iot.telemetry.max_stale_seconds', 600);
        $ageSeconds = abs(CarbonImmutable::now()->diffInSeconds($this->recordedAt, false));

        if ($ageSeconds > $maxStale) {
            throw ValidationException::withMessages([
                'telemetry' => "Stale telemetry rejected: recorded_at is {$ageSeconds}s old (max {$maxStale}s).",
            ]);
        }

        $voltageMax = (float) config('iot.telemetry.voltage_max', 500);
        $currentMax = (float) config('iot.telemetry.current_max', 100);
        $tempMax    = (float) config('iot.telemetry.temperature_max', 85);
        $tempMin    = (float) config('iot.telemetry.temperature_min', -20);

        if ((float) $this->voltage > $voltageMax) {
            throw ValidationException::withMessages([
                'voltage' => "Voltage {$this->voltage}V exceeds safe maximum of {$voltageMax}V.",
            ]);
        }

        if ((float) $this->current > $currentMax) {
            throw ValidationException::withMessages([
                'current' => "Current {$this->current}A exceeds safe maximum of {$currentMax}A.",
            ]);
        }

        if ($this->temperatureC !== null) {
            $temp = (float) $this->temperatureC;
            if ($temp > $tempMax || $temp < $tempMin) {
                throw ValidationException::withMessages([
                    'temperature_c' => "Temperature {$this->temperatureC}°C is outside safe range [{$tempMin}, {$tempMax}].",
                ]);
            }
        }
    }

    public function isStale(): bool
    {
        $maxStale = (int) config('iot.telemetry.max_stale_seconds', 600);

        return abs(CarbonImmutable::now()->diffInSeconds($this->recordedAt, false)) > $maxStale;
    }
}
