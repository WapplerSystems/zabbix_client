<?php

namespace WapplerSystems\ZabbixClient\Operation;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\SingletonInterface;
use WapplerSystems\ZabbixClient\Attribute\MonitoringOperation;
use WapplerSystems\ZabbixClient\OperationResult;


/**
 * A Operation which returns the current disk space
 *
 * Optional parameter "path": a directory inside the project path (default: the project path).
 *
 * @author Tobias Liebig <tobias.liebig@typo3.org>
 *
 */
#[MonitoringOperation('GetDiskSpace')]
class GetDiskSpace implements IOperation, SingletonInterface
{
    /**
     * @param array $parameter
     * @return OperationResult
     */
    public function execute(array $parameter = []): OperationResult
    {
        $projectPath = $this->getProjectPath();
        $path = $projectPath;
        if (!empty($parameter['path'])) {
            $requested = is_string($parameter['path']) ? realpath($parameter['path']) : false;
            if ($requested === false
                || ($requested !== $projectPath && !str_starts_with($requested, rtrim($projectPath, '/') . '/'))
            ) {
                return new OperationResult(false, 'Parameter "path" must be an existing directory inside the project path');
            }
            $path = $requested;
        }

        return new OperationResult(true, [
            'total' => disk_total_space($path),
            'free' => disk_free_space($path),
        ]);
    }

    protected function getProjectPath(): string
    {
        $projectPath = Environment::getProjectPath();
        return realpath($projectPath) ?: $projectPath;
    }
}
