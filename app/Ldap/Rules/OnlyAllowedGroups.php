<?php

namespace App\Ldap\Rules;

use LdapRecord\Models\Model as LdapModel;
use LdapRecord\Laravel\Auth\Rule;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\Log;

class OnlyAllowedGroups implements Rule
{
    /**
     * Разрешённые группы LDAP
     */
    private array $allowedGroups = [
        'cn=labs',
        'cn=domain admins',
        'cn=администраторы домена',
    ];

    public function passes(LdapModel $user, ?EloquentModel $model = null): bool
    {
        $memberOf = $user->getAttribute('memberOf', []);
        
        // Преобразуем в массив, если это строка
        if (!is_array($memberOf)) {
            $memberOf = $memberOf ? [$memberOf] : [];
        }

        if (empty($memberOf)) {
            Log::warning('LDAP user has no memberOf attribute in OnlyAllowedGroups', [
                'user' => $user->getAttribute('samaccountname') ?? $user->getAttribute('cn') ?? 'unknown'
            ]);
            return false;
        }

        // Логируем для отладки
        Log::debug('OnlyAllowedGroups check', [
            'memberOf' => $memberOf,
            'allowedGroups' => $this->allowedGroups
        ]);

        // Проверка по полному DN (регистронезависимо)
        foreach ($memberOf as $dn) {
            $dn = trim($dn);
            foreach ($this->allowedGroups as $allowedGroup) {
                $allowedGroup = trim($allowedGroup);
                
                // Точное совпадение DN (регистронезависимо)
                if (strcasecmp($dn, $allowedGroup) === 0) {
                    Log::info('OnlyAllowedGroups: exact DN match', ['dn' => $dn, 'allowed' => $allowedGroup]);
                    return true;
                }

                // Проверка по CN в составе полного DN (регистронезависимо)
                // Например, если memberOf содержит "CN=labs,OU=Groups,DC=example,DC=com"
                // и allowedGroup = "cn=labs", то должно совпасть
                $cn = $this->extractCn($allowedGroup);
                if ($cn && preg_match('/cn\s*=\s*' . preg_quote($cn, '/') . '(?:,|$)/iu', $dn)) {
                    Log::info('OnlyAllowedGroups: CN match', ['dn' => $dn, 'allowed' => $allowedGroup, 'cn' => $cn]);
                    return true;
                }
            }
        }

        Log::warning('OnlyAllowedGroups: user does not belong to allowed groups', [
            'user' => $user->getAttribute('samaccountname') ?? $user->getAttribute('cn') ?? 'unknown',
            'memberOf' => $memberOf,
            'allowedGroups' => $this->allowedGroups
        ]);

        return false;
    }

    /**
     * Извлекает CN из строки группы
     * Например: "cn=labs" -> "labs"
     */
    private function extractCn(string $group): ?string
    {
        $group = trim($group);
        if (preg_match('/^cn\s*=\s*(.+?)(?:,|$)/i', $group, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    public function message(): string
    {
        return 'Доступ разрешён только участникам разрешённых групп.';
    }
}