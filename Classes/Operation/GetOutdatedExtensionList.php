<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\OperationResult;
use WapplerSystems\ZabbixClient\Utility\TerExtensionInformation;

/**
 * An Operation that returns a comma separated list of outdated extensions
 * (TER review state -2 of the installed version), or false if there are none.
 */
#[MonitoringOperation('GetOutdatedExtensionList')]
class GetOutdatedExtensionList implements IOperation, SingletonInterface
{
    /**
     * @param array $parameter "scope": loaded, existing or empty for both
     */
    public function execute(array $parameter = []): OperationResult
    {
        $scope = $parameter['scope'] ?? '';
        $extensions = GeneralUtility::makeInstance(TerExtensionInformation::class)
            ->findExtensionsByReviewState(TerExtensionInformation::REVIEW_STATE_OUTDATED);

        $exts = match ($scope) {
            'loaded' => $extensions['loaded'],
            'existing' => $extensions['existing'],
            default => array_merge($extensions['loaded'], $extensions['existing']),
        };

        if ($exts === []) {
            return new OperationResult(true, false);
        }

        return new OperationResult(true, implode(',', array_column($exts, 'extensionKey')));
    }
}
