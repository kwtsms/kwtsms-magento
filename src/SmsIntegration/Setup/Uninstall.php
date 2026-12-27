<?php
/**
 * Removes the module's settings (with the API password) and tables on
 * bin/magento module:uninstall --remove-data KwtSms_SmsIntegration.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Setup;

use KwtSms\SmsIntegration\Model\LoginState;
use KwtSms\SmsIntegration\Setup\Patch\Data\InsertDefaultTemplates;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\Setup\UninstallInterface;

class Uninstall implements UninstallInterface
{
    /**
     * Remove settings and tables.
     *
     * @param SchemaSetupInterface $setup
     * @param ModuleContextInterface $context
     * @return void
     */
    public function uninstall(SchemaSetupInterface $setup, ModuleContextInterface $context): void
    {
        $setup->startSetup();
        $connection = $setup->getConnection();
        $connection->delete($setup->getTable('core_config_data'), ['path LIKE ?' => 'kwtsms/%']);
        $connection->delete($setup->getTable('flag'), ['flag_code = ?' => LoginState::FLAG]);
        // without this a later install would skip the default templates
        $connection->delete($setup->getTable('patch_list'), ['patch_name = ?' => InsertDefaultTemplates::class]);
        foreach (['kwtsms_sms_log', 'kwtsms_sms_template', 'kwtsms_gateway_data'] as $table) {
            $connection->dropTable($setup->getTable($table));
        }
        $setup->endSetup();
    }
}
