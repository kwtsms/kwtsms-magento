<?php
/**
 * SMS log credits column.
 *
 * The credits column is decimal(12,4), so the grid showed 1.0000; this shows 1 or 1.5.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Ui\Component\Listing\Columns;

use Magento\Ui\Component\Listing\Columns\Column;

class Credits extends Column
{
    /**
     * Trim the trailing zeros of each credits value.
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (isset($dataSource['data']['items'])) {
            $name = $this->getData('name');
            foreach ($dataSource['data']['items'] as &$item) {
                if (isset($item[$name]) && is_numeric($item[$name])) {
                    $item[$name] = rtrim(rtrim(number_format((float) $item[$name], 4, '.', ''), '0'), '.');
                }
            }
        }
        return $dataSource;
    }
}
