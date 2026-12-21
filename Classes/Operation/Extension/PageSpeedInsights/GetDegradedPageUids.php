<?php

namespace WapplerSystems\ZabbixClient\Operation\Extension\PageSpeedInsights;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\Exception\InvalidArgumentException;
use WapplerSystems\ZabbixClient\Operation\IOperation;
use WapplerSystems\ZabbixClient\OperationResult;


/**
 * An Operation that returns the version of an installed extension
 *
 */
#[MonitoringOperation('PageSpeedInsights_GetDegradedPageUids')]
class GetDegradedPageUids implements IOperation, SingletonInterface
{
    /**
     *
     * @param array $parameter None
     * @return OperationResult The extension version
     */
    public function execute(array $parameter = []): OperationResult
    {
        if (!ExtensionManagementUtility::isLoaded('pagespeedinsights')) {
            return new OperationResult(false, '');
        }


        if (!isset($parameter['strategy']) || $parameter['strategy'] === '') {
            throw new InvalidArgumentException('no strategy set');
        }

        if (!isset($parameter['field']) || $parameter['field'] === '') {
            throw new InvalidArgumentException('no field set');
        }

        // the field name is used as column: only allow real columns of the results table
        if (!is_string($parameter['field']) || !self::isResultColumn($parameter['field'])) {
            throw new InvalidArgumentException('field is not a column of tx_pagespeedinsights_results');
        }
        if (!is_string($parameter['strategy'])) {
            throw new InvalidArgumentException('strategy must be a string');
        }

        $uids = self::getDegradedPageIds($parameter['field'],$parameter['strategy']);

        return new OperationResult(false, implode(',',$uids));
    }


    public static function getDegradedPageIds($field, $strategy):array {

        $pageIds = [];

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $conditions = [
            $queryBuilder->expr()->eq('tx_pagespeedinsights_check', 1)
        ];
        $pages = $queryBuilder
            ->select('uid')
            ->from('pages')
            // the only predicate compares with the integer literal 1
            // nosemgrep: typo3-raw-sql-from-input
            ->where(...$conditions)
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($pages as $page) {
            $trend = self::getTrendOfPage((int)$page['uid'], $strategy, $field);
            if ($trend < 0) {
                $pageIds[] = $page['uid'];
            }
        }

        return $pageIds;
    }

    /**
     * Returns if the value is going down or up in a period
     * 1: better
     * 0: no change
     * -1: degraded
     *
     * @return int
     */
    public static function getTrendOfPage(int $pageId, $strategy, $field) : int {

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_pagespeedinsights_results');

        $conditions = [];

        if (!empty($pageId)) {
            $conditions[] = $queryBuilder->expr()->eq('page_id', $pageId);
        }
        if (!empty($strategy)) {
            $conditions[] = $queryBuilder->expr()->eq('strategy', $queryBuilder->createNamedParameter($strategy));
        }

        // get the best value

        $data = $queryBuilder
            ->addSelectLiteral(
                // max() quotes $field as identifier; execute() admits only the result columns of isResultColumn()
                // nosemgrep: typo3-raw-sql-from-input
                $queryBuilder->expr()->max($field, 'max')
            )
            ->from('tx_pagespeedinsights_results')
            ->where(...$conditions)
            ->executeQuery()
            ->fetchAssociative();
        $maxValue = (int)($data['max'] ?? 0);


        // get the last value

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_pagespeedinsights_results');

        $constraints = [
            $queryBuilder->expr()->eq('t3ver_id', 0)
        ];
        if ($pageId > 0) {
            $constraints[] = $queryBuilder->expr()->eq('page_id', $pageId);
        }
        if (!empty($strategy)) {
            $constraints[] = $queryBuilder->expr()->eq('strategy', $queryBuilder->createNamedParameter($strategy));
        }
        $data = $queryBuilder
            ->select($field.' as value')
            ->from('tx_pagespeedinsights_results')
            // the predicates compare with integers or bind $strategy with createNamedParameter()
            // nosemgrep: typo3-raw-sql-from-input
            ->where(...$constraints)
            ->orderBy('tstamp', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        $currentValue = (int)($data['value'] ?? 0);

        if ($maxValue === $currentValue) {
            return 0;
        }
        return ($maxValue > $currentValue) ? -1 : 1;
    }

    private static function isResultColumn(string $field): bool
    {
        $columns = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_pagespeedinsights_results')
            ->createSchemaManager()
            ->listTableColumns('tx_pagespeedinsights_results');
        foreach ($columns as $column) {
            if (strcasecmp($column->getName(), $field) === 0) {
                return true;
            }
        }
        return false;
    }
}
