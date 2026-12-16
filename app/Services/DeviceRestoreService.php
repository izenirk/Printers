<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Проверка конфликтов и восстановление устройств из архива. */
class DeviceRestoreService
{
    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Device>
     */
    public function archivedDevices(array $ids): Collection
    {
        return Device::query()
            ->with(['cabinet', 'hardwareModel'])
            ->whereIn('id', $ids)
            ->whereNotNull('archived_at')
            ->get();
    }

    /**
     * @return array{devices: array<int, array<string, mixed>>, has_conflicts: bool}
     */
    public function preview(Collection $devices): array
    {
        $payload = $devices
            ->map(fn (Device $device) => $this->devicePreviewPayload($device))
            ->values()
            ->all();

        $hasConflicts = collect($payload)->contains(fn (array $row) => $row['has_conflicts']);

        return [
            'devices' => $payload,
            'has_conflicts' => $hasConflicts,
        ];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $overridesByDeviceId
     */
    public function restore(Collection $devices, array $overridesByDeviceId = []): int
    {
        if ($devices->isEmpty()) {
            return 0;
        }

        $entries = $this->buildRestoreEntries($devices, $overridesByDeviceId);
        $this->assertRestoreEntriesValid($entries);

        $restored = 0;
        foreach ($devices as $device) {
            $entry = $entries[(int) $device->id];
            $before = [
                'inv' => (string) $device->inv,
                'serial_number' => (string) $device->serial_number,
                'ip' => $device->ip ? (string) $device->ip : null,
            ];
            $update = ['archived_at' => null];

            foreach (['inv', 'serial_number', 'ip'] as $field) {
                if ($entry[$field] !== $before[$field]) {
                    $update[$field] = $entry[$field];
                }
            }

            $device->update($update);

            $description = 'Устройство восстановлено из архива';
            $fieldChanges = $this->changedRestoreFields($before, $entry);
            if ($fieldChanges !== []) {
                $description .= ' (изменены: '.implode(', ', $fieldChanges).')';
            }

            try {
                activity()->causedBy(auth()->user())->performedOn($device)->log($description);
            } catch (\Throwable $e) {
            }

            $restored++;
        }

        return $restored;
    }

    /**
     * @return array<string, mixed>
     */
    private function devicePreviewPayload(Device $device): array
    {
        $conflicts = $this->detectActiveConflicts($device);

        return [
            'id' => $device->id,
            'inv' => $device->inv,
            'serial_number' => $device->serial_number,
            'ip' => $device->ip,
            'model_name' => $device->hardwareModel?->name,
            'conflicts' => $conflicts,
            'has_conflicts' => $conflicts !== [],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function detectActiveConflicts(Device $device): array
    {
        $query = Device::query()->notArchived();
        $conflicts = [];

        if ($query->clone()->where('inv', $device->inv)->exists()) {
            $conflicts['inv'] = 'Устройство с таким инв. номером уже есть в учёте (не в архиве).';
        }
        if ($query->clone()->where('serial_number', $device->serial_number)->exists()) {
            $conflicts['serial_number'] = 'Устройство с таким серийным номером уже есть в учёте (не в архиве).';
        }
        $ip = trim((string) ($device->ip ?? ''));
        if ($ip !== '' && $query->clone()->where('ip', $ip)->exists()) {
            $conflicts['ip'] = 'Устройство с таким IP-адресом уже есть в учёте (не в архиве).';
        }

        return $conflicts;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $overridesByDeviceId
     * @return array<int, array{inv: string, serial_number: string, ip: ?string}>
     */
    private function buildRestoreEntries(Collection $devices, array $overridesByDeviceId): array
    {
        $entries = [];

        foreach ($devices as $device) {
            $overrides = $overridesByDeviceId[$device->id] ?? $overridesByDeviceId[(string) $device->id] ?? [];
            $entries[(int) $device->id] = [
                'inv' => $this->normalizeInv($overrides['inv'] ?? $device->inv),
                'serial_number' => $this->normalizeSerial($overrides['serial_number'] ?? $device->serial_number),
                'ip' => $this->normalizeIp($overrides['ip'] ?? $device->ip),
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, array{inv: string, serial_number: string, ip: ?string}>  $entries
     */
    private function assertRestoreEntriesValid(array $entries): void
    {
        $errors = [];

        foreach ($entries as $deviceId => $entry) {
            $prefix = "overrides.{$deviceId}.";

            if ($entry['inv'] === '') {
                $errors[$prefix.'inv'] = 'Укажите инв. номер.';
            }
            if ($entry['serial_number'] === '') {
                $errors[$prefix.'serial_number'] = 'Укажите серийный номер.';
            }
            if ($entry['ip'] !== null && ! filter_var($entry['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $errors[$prefix.'ip'] = 'Введите корректный IPv4-адрес.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $activeQuery = Device::query()->notArchived();

        foreach ($entries as $deviceId => $entry) {
            $prefix = "overrides.{$deviceId}.";

            if ($activeQuery->clone()->where('inv', $entry['inv'])->exists()) {
                $errors[$prefix.'inv'] = 'Устройство с таким инв. номером уже есть в учёте (не в архиве).';
            }
            if ($activeQuery->clone()->where('serial_number', $entry['serial_number'])->exists()) {
                $errors[$prefix.'serial_number'] = 'Устройство с таким серийным номером уже есть в учёте (не в архиве).';
            }
            if ($entry['ip'] !== null && $activeQuery->clone()->where('ip', $entry['ip'])->exists()) {
                $errors[$prefix.'ip'] = 'Устройство с таким IP-адресом уже есть в учёте (не в архиве).';
            }
        }

        $this->assertNoDuplicatesWithinBatch($entries, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, array{inv: string, serial_number: string, ip: ?string}>  $entries
     * @param  array<string, string>  $errors
     */
    private function assertNoDuplicatesWithinBatch(array $entries, array &$errors): void
    {
        $seenInv = [];
        $seenSerial = [];
        $seenIp = [];

        foreach ($entries as $deviceId => $entry) {
            $prefix = "overrides.{$deviceId}.";

            if (isset($seenInv[$entry['inv']])) {
                $errors[$prefix.'inv'] = 'Инв. номер совпадает с другим восстанавливаемым устройством.';
            } else {
                $seenInv[$entry['inv']] = true;
            }

            if (isset($seenSerial[$entry['serial_number']])) {
                $errors[$prefix.'serial_number'] = 'Серийный номер совпадает с другим восстанавливаемым устройством.';
            } else {
                $seenSerial[$entry['serial_number']] = true;
            }

            if ($entry['ip'] !== null) {
                if (isset($seenIp[$entry['ip']])) {
                    $errors[$prefix.'ip'] = 'IP-адрес совпадает с другим восстанавливаемым устройством.';
                } else {
                    $seenIp[$entry['ip']] = true;
                }
            }
        }
    }

    /**
     * @param  array{inv: string, serial_number: string, ip: ?string}  $before
     * @param  array{inv: string, serial_number: string, ip: ?string}  $entry
     * @return array<int, string>
     */
    private function changedRestoreFields(array $before, array $entry): array
    {
        $labels = [
            'inv' => 'инв. номер',
            'serial_number' => 'серийный номер',
            'ip' => 'IP',
        ];
        $changed = [];

        foreach ($labels as $field => $label) {
            if ($before[$field] !== $entry[$field]) {
                $changed[] = $label;
            }
        }

        return $changed;
    }

    private function normalizeInv(mixed $value): string
    {
        return trim((string) $value);
    }

    private function normalizeSerial(mixed $value): string
    {
        return trim((string) $value);
    }

    private function normalizeIp(mixed $value): ?string
    {
        $ip = trim((string) $value);

        return $ip === '' ? null : $ip;
    }
}
