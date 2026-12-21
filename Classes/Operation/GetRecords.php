<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Doctrine\DBAL\ArrayParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\OperationResult;

/**
 * An Operation that returns records matched by field name(s) and value(s) as an array (excluding protected record details like be_user password).
 * This operation should be SQL injection safe. The table has to be mapped in the TCA.
 *
 * @author Martin Ficzel <martin@work.de>
 * @author Thomas Hempel <thomas@work.de>
 * @author Christopher Hlubek <hlubek@networkteam.com>
 * @author Tobias Liebig <liebig@networkteam.com>
 *
 */
#[MonitoringOperation('GetRecords')]
class GetRecords implements IOperation, SingletonInterface
{
    /**
     * An array of tables and table fields that should be cleared before sending.
     *
     * @var array
     */
    protected $protectedFieldsByTable = [
        'be_users' => ['password', 'uc'],
        'fe_users' => ['password'],
    ];

    /**
     * @var array
     */
    protected $implicitFields = ['uid', 'pid', 'deleted', 'hidden'];

    /**
     * Get record data from the given table and uid
     *
     * @param array $parameter A table 'table', field name 'field' and the value 'value' to find the record
     * @return OperationResult A set of records as an array or FALSE if no record was found
     */
    public function execute(array $parameter = []): OperationResult
    {
        $table = $parameter['table'] ?? null;
        $field = $parameter['field'] ?? null;
        $value = $parameter['value'] ?? null;
        $checkEnableFields = ($parameter['checkEnableFields'] ?? false) == true;

        if (!is_string($table) || !isset($GLOBALS['TCA'][$table])) {
            return new OperationResult(false, 'Table [' . (is_string($table) ? $table : '') . '] not found in the TCA');
        }

        // Column names and filter values come straight from the request: every column must be a
        // TCA column (or an implicit field), filtering on protected fields is not allowed, and all
        // values are bound as parameters. ExpressionBuilder::in() would inline them as raw SQL.
        if (is_array($field) && is_array($value)) {
            foreach ($field as $column) {
                if (!$this->isQueryableColumn($table, $column)) {
                    return new OperationResult(false, 'Field [' . (is_string($column) ? $column : '') . '] of table [' . $table . '] not found in the TCA');
                }
            }
            foreach ($value as $column => $columnValue) {
                if (!$this->isQueryableColumn($table, $column)) {
                    return new OperationResult(false, 'Field [' . $column . '] of table [' . $table . '] not found in the TCA');
                }
                if (is_array($columnValue)) {
                    if ($columnValue === [] || array_filter($columnValue, static fn($v): bool => !is_scalar($v)) !== []) {
                        return new OperationResult(false, 'Value of field [' . $column . '] must be a non-empty list of scalar values');
                    }
                } elseif (!is_scalar($columnValue)) {
                    return new OperationResult(false, 'Value of field [' . $column . '] must be a scalar value');
                }
            }
        } elseif (is_string($field) && is_scalar($value)) {
            if (!$this->isQueryableColumn($table, $field)) {
                return new OperationResult(false, 'Field [' . $field . '] of table [' . $table . '] not found in the TCA');
            }
        } else {
            return new OperationResult(false, 'Parameters [field] and [value] must both be scalar values or both be arrays');
        }

        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
            if (!$checkEnableFields) {
                $queryBuilder->getRestrictions()->removeAll();
            }
            $queryBuilder->select('*')->from($table);

            if (!is_array($field)) {
                $queryBuilder->where(
                    $queryBuilder->expr()->eq($field, $queryBuilder->createNamedParameter((string)$value))
                );
            } else {
                foreach ($value as $key => $val) {
                    if (is_array($val)) {
                        $queryBuilder->andWhere(
                            $queryBuilder->expr()->in(
                                $key,
                                $queryBuilder->createNamedParameter(array_map('strval', array_values($val)), ArrayParameterType::STRING)
                            )
                        );
                    } else {
                        $queryBuilder->andWhere(
                            $queryBuilder->expr()->eq($key, $queryBuilder->createNamedParameter((string)$val))
                        );
                    }
                }
            }

            $result = $queryBuilder->executeQuery();
            $records = [];
            while ($record = $result->fetchAssociative()) {
                foreach ($this->protectedFieldsByTable[$table] ?? [] as $protectedField) {
                    unset($record[$protectedField]);
                }
                $records[] = $record;
            }

            return new OperationResult(true, $records);
        } catch (\Throwable $e) {
            return new OperationResult(false, 'Error when executing SQL: [' . $e->getMessage() . ']');
        }
    }

    private function isQueryableColumn(string $table, mixed $column): bool
    {
        if (!is_string($column) || $column === '') {
            return false;
        }
        if (in_array($column, $this->protectedFieldsByTable[$table] ?? [], true)) {
            return false;
        }
        return isset($GLOBALS['TCA'][$table]['columns'][$column]) || in_array($column, $this->implicitFields, true);
    }
}
