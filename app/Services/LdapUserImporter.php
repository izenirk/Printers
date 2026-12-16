<?php

namespace App\Services;

use App\Models\User;
use LdapRecord\Connection;
use LdapRecord\Query\Builder as LdapQueryBuilder;
use Illuminate\Support\Facades\Log;

class LdapUserImporter
{
    /**
     * Синхронизирует пользователя из LDAP в БД или создает нового
     */
    public function syncUser(string $username, string $password): ?User
    {
        try {
            $ldapUser = $this->findAndAuthenticateUser($username, $password);
            if (!$ldapUser) {
                return null;
            }

            if (!$this->checkLdapRules($ldapUser)) {
                Log::warning("LDAP user {$username} does not pass access rules");
                return null;
            }

            $login = $this->getLdapAttribute($ldapUser, ['samaccountname', 'uid', 'cn']);
            $lastName = $this->getLdapAttribute($ldapUser, ['sn', 'surname']);
            $firstName = $this->getLdapAttribute($ldapUser, ['givenname', 'givenName', 'gn']);

            if (!$login) {
                Log::error("Cannot determine login for LDAP user: {$username}");
                return null;
            }

            $user = User::firstOrNew(['login' => $login]);
            $isNewUser = !$user->exists;
            $needsUpdate = $isNewUser ||
                $user->last_name !== $lastName ||
                $user->first_name !== $firstName;

            if ($needsUpdate) {
                $user->fill([
                    'login' => $login,
                    'first_name' => $firstName ?? '',
                    'last_name' => $lastName ?? '',
                    'role' => $isNewUser ? false : ($user->role ?? false),
                ]);
                $user->save();
            }

            return $user;
        } catch (\Exception $e) {
            Log::error('LDAP sync error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return null;
        }
    }

    /**
     * Находит и аутентифицирует пользователя в LDAP
     */
    protected function findAndAuthenticateUser(string $username, string $password): ?array
    {
        $config = config('ldap.connections.default');
        $connection = new Connection($config);

        try {
            $connection->connect();
            $query = $connection->query();

            // Поиск по samaccountname, uid, cn
            foreach (['samaccountname', 'uid', 'cn'] as $attr) {
                try {
                    $results = $query->select(['dn', 'distinguishedname', 'samaccountname', 'uid', 'cn', 'sn', 'givenname', 'memberof'])
                        ->where($attr, '=', $username)
                        ->limit(1)
                        ->get();

                    if (!empty($results)) {
                        $ldapUser = $results[0];
                        $userDn = $ldapUser['dn'] ?? $ldapUser['distinguishedname'] ?? $ldapUser['DN'] ?? null;

                        if ($userDn && $connection->auth()->attempt($userDn, $password)) {
                            return $ldapUser;
                        }
                    }
                } catch (\Exception $e) {
                    Log::debug("LDAP search by {$attr} failed: " . $e->getMessage());
                }
            }

            Log::warning("LDAP user not found or authentication failed: {$username}");
            return null;
        } catch (\Exception $e) {
            Log::error('LDAP authentication error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return null;
        } finally {
            $connection->disconnect();
        }
    }

    /**
     * Проверяет правила LDAP доступа
     */
    protected function checkLdapRules(array $ldapUser): bool
    {
        $allowedGroups = [
            'cn=labs',
            'cn=domain admins',
            'cn=администраторы домена',
        ];

        // Получаем memberOf из разных возможных ключей
        $memberOf = $ldapUser['memberof'] ?? $ldapUser['memberOf'] ?? $ldapUser['MEMBEROF'] ?? null;
        
        if (!$memberOf) {
            Log::warning('LDAP user has no memberOf attribute', ['user' => $ldapUser['samaccountname'] ?? $ldapUser['cn'] ?? 'unknown']);
            return false;
        }

        // Преобразуем в массив, если это строка
        $memberOfList = is_array($memberOf) ? $memberOf : [$memberOf];
        
        // Логируем для отладки
        Log::debug('LDAP memberOf groups', [
            'groups' => $memberOfList,
            'allowed' => $allowedGroups
        ]);

        // Проверка по полному DN (регистронезависимо)
        foreach ($memberOfList as $dn) {
            $dnLower = mb_strtolower(trim($dn));
            foreach ($allowedGroups as $allowedGroup) {
                $allowedLower = mb_strtolower(trim($allowedGroup));
                
                // Точное совпадение DN
                if ($dnLower === $allowedLower) {
                    Log::info('LDAP group match (exact DN)', ['dn' => $dn, 'allowed' => $allowedGroup]);
                    return true;
                }
            }
        }

        // Проверка по CN в составе полного DN
        foreach ($memberOfList as $dn) {
            $dnLower = mb_strtolower(trim($dn));
            foreach ($allowedGroups as $allowedGroup) {
                // Извлекаем CN из allowedGroup
                $cnPattern = $this->extractCnFromGroup($allowedGroup);
                if ($cnPattern && preg_match('/cn\s*=\s*' . preg_quote($cnPattern, '/') . '(?:,|$)/iu', $dn)) {
                    Log::info('LDAP group match (by CN)', ['dn' => $dn, 'allowed' => $allowedGroup, 'cn' => $cnPattern]);
                    return true;
                }
            }
        }

        Log::warning('LDAP user does not belong to allowed groups', [
            'user' => $ldapUser['samaccountname'] ?? $ldapUser['cn'] ?? 'unknown',
            'memberOf' => $memberOfList,
            'allowed' => $allowedGroups
        ]);

        return false;
    }

    /**
     * Извлекает CN из строки группы
     * Например: "cn=labs" -> "labs"
     */
    private function extractCnFromGroup(string $group): ?string
    {
        $group = trim($group);
        if (preg_match('/^cn\s*=\s*(.+?)(?:,|$)/i', $group, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    /**
     * @deprecated Этот метод больше не используется
     */
    protected function isMemberOfGroup(Connection $connection, array $ldapUser, string $groupName): bool
    {
        // Если вы НЕ используете этот метод — просто удалите его.
        // Но если оставляете — вот исправленная версия без ошибок IDE и с корректным LDAP:

        $baseDn = config('ldap.connections.default.base_dn');
        $query = $connection->query();

        $expectedPath = 'УЦИТ';

        /** @var LdapQueryBuilder $query */
        $groupResults = $query->select(['dn', 'distinguishedname', 'sAMAccountName', 'cn', 'member', 'groupType', 'objectClass'])
            ->where('sAMAccountName', '=', $groupName)
            ->orWhere('cn', '=', $groupName)
            ->where('distinguishedname', '=', "*{$expectedPath}*") // ← только distinguishedname, без dn!
            ->get();

        // Остальной код можно оставить, но учтите: поиск по `dn` в фильтре НЕ РАБОТАЕТ в LDAP.
        // Поэтому убрано ->orWhere('dn', ...)

        foreach ($groupResults as $group) {
            // ... ваша логика проверки группы ...
        }

        return false;
    }

    /**
     * Получает атрибут из LDAP объекта
     */
    protected function getLdapAttribute($ldapUser, array $attributeNames): ?string
    {
        if (is_array($ldapUser)) {
            foreach ($attributeNames as $attr) {
                $attrLower = strtolower($attr);
                foreach ([$attr, $attrLower, strtoupper($attr)] as $key) {
                    if (isset($ldapUser[$key])) {
                        $value = $ldapUser[$key];
                        return is_array($value) && !empty($value) ? (string) $value[0] : (string) $value;
                    }
                }
            }
        } elseif (is_object($ldapUser) && method_exists($ldapUser, 'getAttribute')) {
            foreach ($attributeNames as $attr) {
                try {
                    $value = $ldapUser->getAttribute($attr);
                    if (is_array($value) && !empty($value)) {
                        return (string) $value[0];
                    } elseif ($value) {
                        return (string) $value;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
        }

        return null;
    }
}