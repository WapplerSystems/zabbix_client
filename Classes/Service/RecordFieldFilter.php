<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Service;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

/**
 * Decides which columns GetRecord/GetRecords must neither return nor filter on: credentials,
 * tokens, MFA data and user settings. A column is hidden when
 *  - it is listed explicitly for its table,
 *  - its TCA type is "password" (or an input with eval "password"/"saltedPassword"), or
 *  - its name contains one of the NAME_FRAGMENTS.
 */
class RecordFieldFilter
{
    /**
     * @var array<string, list<string>>
     */
    public const PROTECTED_FIELDS_BY_TABLE = [
        'be_users' => ['password', 'uc', 'mfa', 'password_reset_token', 'user_settings'],
        'fe_users' => ['password', 'uc', 'mfa', 'felogin_forgotHash', 'password_reset_token'],
    ];

    /**
     * Matched case-insensitively against the column name.
     */
    public const NAME_FRAGMENTS = ['password', 'passwd', 'token', 'secret', 'hash', 'mfa', 'apikey', 'api_key', 'private_key', 'privatekey'];

    public function isProtectedField(string $table, string $field): bool
    {
        if (in_array(strtolower($field), array_map('strtolower', self::PROTECTED_FIELDS_BY_TABLE[$table] ?? []), true)) {
            return true;
        }
        $lowerField = strtolower($field);
        foreach (self::NAME_FRAGMENTS as $fragment) {
            if (str_contains($lowerField, $fragment)) {
                return true;
            }
        }
        $config = $GLOBALS['TCA'][$table]['columns'][$field]['config'] ?? null;
        if (is_array($config)) {
            if (($config['type'] ?? '') === 'password') {
                return true;
            }
            $eval = array_map('trim', explode(',', strtolower((string)($config['eval'] ?? ''))));
            if (in_array('password', $eval, true) || in_array('saltedpassword', $eval, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function removeProtectedFields(string $table, array $record): array
    {
        foreach (array_keys($record) as $field) {
            if ($this->isProtectedField($table, (string)$field)) {
                unset($record[$field]);
            }
        }
        return $record;
    }
}
