<?php

namespace App\Support;

/** ФИО/логин человека из payload или ответа API сервера заявок. */
final class ExternalRequestPersonLabel
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function fromDetails(?array $details, string $personKey = 'creator'): string
    {
        if (! is_array($details)) {
            return '';
        }

        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $person = is_array($request[$personKey] ?? null) ? $request[$personKey] : [];
        if ($person === [] && is_array($details[$personKey] ?? null)) {
            $person = $details[$personKey];
        }

        return self::fromPerson(is_array($person) ? $person : null);
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function fioFromDetails(?array $details, string $personKey = 'creator'): string
    {
        if (! is_array($details)) {
            return '';
        }

        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $person = is_array($request[$personKey] ?? null) ? $request[$personKey] : [];
        if ($person === [] && is_array($details[$personKey] ?? null)) {
            $person = $details[$personKey];
        }

        return self::fioFromPerson(is_array($person) ? $person : null);
    }

    /**
     * @param  array<string, mixed>|null  $person
     */
    public static function fioFromPerson(?array $person): string
    {
        if (! is_array($person) || $person === []) {
            return '';
        }

        foreach (['fio', 'full_name', 'name'] as $key) {
            $name = self::normalizeToString($person[$key] ?? null);
            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>|null  $person
     */
    public static function loginFromPerson(?array $person): string
    {
        if (! is_array($person) || $person === []) {
            return '';
        }

        return self::normalizeToString($person['login'] ?? $person['username'] ?? null);
    }

    /**
     * @param  array<string, mixed>|null  $person
     */
    public static function fromPerson(?array $person): string
    {
        if (! is_array($person) || $person === []) {
            return '';
        }

        $name = self::normalizeToString($person['fio'] ?? null);
        if ($name === '') {
            $name = self::normalizeToString($person['full_name'] ?? null);
        }
        if ($name === '') {
            $name = self::normalizeToString($person['name'] ?? null);
        }

        $login = self::normalizeToString($person['login'] ?? $person['username'] ?? null);

        if ($name !== '' && $login !== '') {
            return $name.' ('.$login.')';
        }

        return $name !== '' ? $name : $login;
    }

    private static function normalizeToString(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return trim((string) $value);
        }

        return '';
    }
}
