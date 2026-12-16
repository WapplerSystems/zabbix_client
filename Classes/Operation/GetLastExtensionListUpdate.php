<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extensionmanager\Task\UpdateExtensionListTask;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\OperationResult;

#[MonitoringOperation('GetLastExtensionListUpdate')]
class GetLastExtensionListUpdate implements IOperation, SingletonInterface
{

    public function execute(array $parameter = []): OperationResult
    {
        if (!ExtensionManagementUtility::isLoaded('scheduler')) {
            return new OperationResult(true, 0);
        }

        /** @var QueryBuilder $queryBuilder */
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_scheduler_task');
        $queryBuilder->getRestrictions()->removeAll();

        // Since TYPO3 v14 the task type is stored in the column "tasktype";
        // "serialized_task_object" is no longer filled for new tasks.
        $lastExecution = $queryBuilder
            ->selectLiteral('MAX(' . $queryBuilder->quoteIdentifier('lastexecution_time') . ')')
            ->from('tx_scheduler_task')
            ->where(
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq(
                    'tasktype',
                    $queryBuilder->createNamedParameter(UpdateExtensionListTask::class)
                )
            )
            ->executeQuery()
            ->fetchOne();

        return new OperationResult(true, (int)$lastExecution);
    }

}
