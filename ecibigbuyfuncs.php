<?php
/**
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to a commercial license from SARL Ether Creation
 * Use, copy, modification or distribution of this source file without written
 * license agreement from the SARL Ether Creation is strictly forbidden.
 * In order to obtain a license, please contact us: contact@ethercreation.com
 * ...........................................................................
 * INFORMATION SUR LA LICENCE D'UTILISATION
 *
 * L'utilisation de ce fichier source est soumise a une licence commerciale
 * concedee par la societe Ether Creation
 * Toute utilisation, reproduction, modification ou distribution du present
 * fichier source sans contrat de licence ecrit de la part de la SARL Ether Creation est
 * expressement interdite.
 * Pour obtenir une licence, veuillez contacter la SARL Ether Creation a l'adresse: contact@ethercreation.com
 * ...........................................................................
 *
 * @author    Ether Creation SARL <contact@ethercreation.com>
 * @copyright 2008-2023 Ether Creation SARL
 * @license   Commercial license
 * International Registered Trademark & Property of Ether Creation SARL
 */

use ecibigbuy\Catalog;
use ecibigbuy\Eciinfo;
use ecibigbuy\Ecicache;
use ecibigbuy\EciTranslations;
use ecibigbuy\Ecicron;
use ecibigbuy\Ecicronstate;
use ecibigbuy\Suppcarrier;
use ecibigbuy\Ecicategory;
use ecibigbuy\Ecigroup;
use ecibigbuy\Ecicustomer;
use ecibigbuy\Eciaddress;
use ecibigbuy\Ecicrossid;

if (!defined('_CAN_LOAD_FILES_')) {
    exit();
}

class EcibigbuyFuncs extends CarrierModule
{

    const GEN = 'bigbuy';
    public $ucfirst_gen;
    public $ucfirst_name;

    public $id_carrier;

    private $_postErrors = [];

    const INSTALL_SQL_FILE = 'create';
    const FEED_SQL_FILE = 'feed';
    const UNINSTALL_SQL_FILE = 'drop';
    const UPGRADE_SQL_FILE = 'upgrade';

    public $protocol = 'http://';

    /**
     * action sur connexion de client
     */
    const HOOK_CUSTCONX = false;

    /**
     * demo mode
     */
    const DEMO = false;

    /**
     * models to install
     */
    public $models = [
        'seo',
        'suppcarrier',
        'pricerules',
        'apiauth',
        'ecicron',
        'ecicronstage',
        'ecicategory',
        'ecimanufacturer',
        'ecicustomer',
        'ecigroup',
        'eciaddress',
        'ecicrossid',
        'eciinfo',
    ];


    public function __construct(Context $context = null)
    {
        $this->ucfirst_gen = Tools::ucfirst(self::GEN);
        $this->ucfirst_name = Tools::ucfirst($this->name);
        parent::__construct();
        if (!$context) {
            $context = Context::getContext();
        }
        $this->protocol = (((Configuration::get('PS_SSL_ENABLED') == 1) &&
                (Configuration::get('PS_SSL_ENABLED_EVERYWHERE') == 1)) ? 'https://' : 'http://' );
    }

    public function getProtocol()
    {
        $this->protocol = (((Configuration::get('PS_SSL_ENABLED') == 1) &&
                (Configuration::get('PS_SSL_ENABLED_EVERYWHERE') == 1)) ? 'https://' : 'http://' );

        return $this->protocol;
    }

    public function install()
    {
        set_time_limit(0);

        $base_exists = (bool) Db::getInstance()->executeS('SHOW TABLES LIKE "' . _DB_PREFIX_ . 'eci_catalog"');

        if (!parent::install()) {
            $this->_errors[] = 'Error 0 : error during the parent Install';
            return false;
        }

        if (!$this->executeSQLFile(self::INSTALL_SQL_FILE)) {
            $this->_errors[] =  'Error 1 : error during the execution of '.self::INSTALL_SQL_FILE.'.sql file';
            return false;
        }

        if ($base_exists) {
            if (!$this->executeSQLFile(self::UPGRADE_SQL_FILE)) {
                $this->_errors[] =  'Error 2 : error during the execution of '.self::UPGRADE_SQL_FILE.'.sql file';
                return false;
            }
        }

        if (!$this->installModels()) {
            $this->_errors[] = 'Error 3 : error during the installation of models for "' . self::GEN . '"';
            return false;
        }

        if (!$this->executeSQLFile(self::FEED_SQL_FILE)) {
            $this->_errors[] =  'Error 4 : error during the execution of '.self::FEED_SQL_FILE.'.sql file';
            return false;
        }

        if (!$this->installGen()) {
            $this->_errors[] = 'Error 5 : error during the installation of gen "' . self::GEN . '"';
            return false;
        }

        if (version_compare(_PS_VERSION_, '1.5', '<')) {
            $this->_errors[] = "Error 6 : Register the hooks would fail (PS<1.5)";
            return false;
        }
        if (!$this->installHooks()) {
            $this->_errors[] = "Error 7 : Register the hooks failed";
            return false;
        }

        //install general supplier
        self::installECISupplier();

        // install token if not done by another gen
        if (!Eciinfo::getEciInfoToken()) {
            Eciinfo::updateEciInfo('ECO_TOKEN', md5(time() . _COOKIE_KEY_));
        }

        // install employee if not done by another gen
        if (!Eciinfo::getEciInfo('ID_EMPLOYEE')) {
            if (!empty(Context::getContext()->employee->id)) {
                Eciinfo::updateEciInfo('ID_EMPLOYEE', Context::getContext()->employee->id);
            } else {
                Eciinfo::getEciInfoEmployee();
            }
        }

        if (!$this->installTabs() || !Ecicronstate::revMod()) {
            $this->_errors[] = 'Error 8 : error during the installation of tabs for "' . self::GEN . '"';
            return false;
        }

        return true;
    }

    public static function installECISupplier()
    {
        //install general supplier
        $id_eci_supplier = Supplier::getIdByName('EcImport');
        if ($id_eci_supplier) {
            $eci_supplier = new Supplier($id_eci_supplier);
        } else {
            $id_eci_supplier = Eciinfo::getEciInfo('ECI_SUPPLIER');
            $eci_supplier = new Supplier();
            $eci_supplier->name = 'EcImport';
            if ($id_eci_supplier) {
                $eci_supplier->id = (int) $id_eci_supplier;
                $eci_supplier->force_id = true;
                Db::getInstance()->delete('supplier_shop', 'id_supplier = ' . (int) $id_eci_supplier);
            }
            $eci_supplier->add();
        }
        $eci_supplier->active = true;
        $eci_supplier->update();
        $eci_supplier->associateTo(Shop::getCompleteListOfShopsID());
        Eciinfo::updateEciInfo('ECI_SUPPLIER', $eci_supplier->id);

        return $eci_supplier->id;
    }

    public static function installGenSupplier()
    {
        //install gen supplier
        $id_supplier = Supplier::getIdByName(self::GEN);
        if ($id_supplier) {
            $supplier = new Supplier($id_supplier);
        } else {
            $id_manufacturer = Catalog::getEciFournId();
            $supplier = new Supplier();
            $supplier->name = self::GEN;
            if ($id_manufacturer) {
                $supplier->id = (int) $id_manufacturer;
                $supplier->force_id = true;
                Db::getInstance()->delete('supplier_shop', 'id_supplier = ' . (int) $id_manufacturer);
            }
            $supplier->add();
        }
        $supplier->active = true;
        $supplier->update();
        $supplier->associateTo(Shop::getCompleteListOfShopsID());

        return $supplier->id;
    }

    public function installTabs()
    {
        $id_parent_root_tab = 0;
        if (version_compare(_PS_VERSION_, '1.7.0.0', '>=')) {
            $id_parent_root_tab = $this->getTabIdFromClassName('SELL');
            if (!(int)$id_parent_root_tab) {
                $id_parent_root_tab = 2;
            }
        }
        $this->installModuleTab('AdminEci' . $this->ucfirst_gen, Tools::ucfirst(self::GEN), $id_parent_root_tab, true, 'power');
        $id_parent_module_tab = $this->getTabIdFromClassName('AdminEci' . $this->ucfirst_gen);
        $genClass = 'Ec' . self::GEN;
        $hide_tabs_raw = Catalog::getClassConstant($genClass, 'HIDE_TABS', true);
        $hide_tabs = is_array($hide_tabs_raw) ? $hide_tabs_raw : [];
        $spe_tabs = Catalog::getClassConstant($genClass, 'specific_tabs', true);
        $show_API = Catalog::getClassConstant($genClass, 'API_CLASSES', true);
        $show_doc = file_exists(dirname(__FILE__).'/controllers/admin/AdminEci' . $this->ucfirst_gen . 'DocController.php');
        $show_dbf = (bool) Db::getInstance()->executes('SHOW TABLES LIKE "' . _DB_PREFIX_ . 'eci_file_%' . self::GEN . '%"');
        //Parametres
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Parametre',
            $this->l('Parameters'),
            (int)$id_parent_module_tab,
            !in_array('Parameters', $hide_tabs)
        );
        //Carriers
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Suppcarrier',
            $this->l('Carriers'),
            (int)$id_parent_module_tab,
            !in_array('Carriers', $hide_tabs)
        );
        //Catalogue
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Catalogue',
            $this->l('Catalog'),
            (int)$id_parent_module_tab,
            !in_array('Catalog', $hide_tabs)
        );
        //Stock/Prices
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Stockprice',
            $this->l('Stock and prices'),
            (int)$id_parent_module_tab,
            !in_array('Stockprices', $hide_tabs)
        );
        //Category
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Category',
            $this->l('Categories'),
            (int)$id_parent_module_tab,
            !in_array('Categories', $hide_tabs)
        );
        //Manufacturer
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Manufacturer',
            $this->l('Manufacturers'),
            (int)$id_parent_module_tab,
            !in_array('Manufacturers', $hide_tabs)
        );
        //Declinaisons
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Declinaison',
            $this->l('Combinations'),
            (int)$id_parent_module_tab,
            !in_array('Combinations', $hide_tabs)
        );
        //Caractéristiques
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Feature',
            $this->l('Features'),
            (int)$id_parent_module_tab,
            !in_array('Features', $hide_tabs)
        );
        //SEO
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Seo',
            $this->l('SEO'),
            (int)$id_parent_module_tab,
            !in_array('SEO', $hide_tabs)
        );
        //Taxes
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Taxe',
            $this->l('Taxes'),
            (int)$id_parent_module_tab,
            !in_array('Taxes', $hide_tabs)
        );
        //Règles de prix
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Pricerules',
            $this->l('Price rules'),
            (int)$id_parent_module_tab,
            !in_array('Price rules', $hide_tabs)
        );
        //Groups
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Ecigroup',
            $this->l('Groups'),
            (int)$id_parent_module_tab,
            !in_array('Groups', $hide_tabs)
        );
        //Customers
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Ecicustomer',
            $this->l('Customers'),
            (int)$id_parent_module_tab,
            !in_array('Customers', $hide_tabs)
        );
        //Addresses
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Eciaddress',
            $this->l('Addresses'),
            (int)$id_parent_module_tab,
            !in_array('Addresses', $hide_tabs)
        );
        //Prix spécifiques
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Specificprice',
            $this->l('Specific prices'),
            (int)$id_parent_module_tab,
            !in_array('Specific Prices', $hide_tabs)
        );
        //Commande
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Commande',
            $this->l('Orders'),
            (int)$id_parent_module_tab,
            !in_array('Orders', $hide_tabs)
        );
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Commandeext',
            $this->l('Order Modification'),
            (int)$id_parent_module_tab,
            false
        );
        //Suivi
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Suivi',
            $this->l('Orders process'),
            (int)$id_parent_module_tab,
            !in_array('Orders process', $hide_tabs)
        );
        //Taches
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Cron',
            $this->l('Tasks'),
            (int)$id_parent_module_tab,
            !in_array('Tasks', $hide_tabs)
        );
        //Programmes
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Ecicron',
            $this->l('Programmes'),
            (int)$id_parent_module_tab,
            false // !in_array('Programmes', $hide_tabs)
        );
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Ecicronstage',
            $this->l('Phases'),
            (int)$id_parent_module_tab,
            false // !in_array('Phases', $hide_tabs)
        );
        //Logs
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Log',
            $this->l('Logs'),
            (int)$id_parent_module_tab,
            !in_array('Logs', $hide_tabs)
        );
        //BjsReader
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Bjsreader',
            $this->l('Bjs Reader'),
            (int)$id_parent_module_tab,
            !in_array('Bjs Reader', $hide_tabs)
        );
        //DbfViewer
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Dbfviewer',
            $this->l('Dbf Viewer'),
            (int)$id_parent_module_tab,
            ((bool) $show_dbf) && !in_array('Dbf Viewer', $hide_tabs)
        );
        //API Authorizations
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Apiauth',
            $this->l('API Authorizations'),
            (int)$id_parent_module_tab,
            ((bool) $show_API) && !in_array('API Authorizations', $hide_tabs)
        );
        //Doc
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Doc',
            $this->l('Documentation'),
            (int)$id_parent_module_tab,
            $show_doc && !in_array('Documentation', $hide_tabs)
        );
        //BDD viewer
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Dbview',
            $this->l('DB viewer'),
            (int)$id_parent_module_tab,
            false
        );
        //Article viewer
        $this->installModuleTab(
            'AdminEci' . $this->ucfirst_gen . 'Article',
            $this->l('Article search'),
            (int)$id_parent_module_tab,
            false
        );
        //install specific tabs
        if ($spe_tabs) {
            foreach ($spe_tabs as $spe_tab) {
                if (isset($spe_tab['class']) && isset($spe_tab['name'])) {
                    $active = $spe_tab['active'] ?? true;
                    $this->installModuleTab(
                        'AdminEci' . $this->ucfirst_gen . $spe_tab['class'],
                        EciTranslations::getInstance()->translate($spe_tab['name'], get_class(), $this->context->language->iso_code),
                        (int)$id_parent_module_tab,
                        $active
                    );
                }
            }
        }

        return true;
    }
    
    public function getTabIdFromClassName($className)
    {
        return Db::getInstance()->getValue('SELECT id_tab FROM '._DB_PREFIX_.'tab WHERE class_name LIKE "'.pSQL($className).'"');
    }

    public function uninstallTabs()
    {
        $moduleTabs = Tab::getCollectionFromModule($this->name);
        if (!empty($moduleTabs)) {
            foreach ($moduleTabs as $moduleTab) {
                $moduleTab->delete();
            }
        }

        return true;
    }

    public function installModels()
    {
        $all_models = $this->models;
        $my_models = Catalog::getClassConstant('Ec' . self::GEN, 'my_models', true);
        if ($my_models && is_array($my_models)) {
            $all_models = array_merge($this->models, array_values($my_models));
        }
        
        foreach ($all_models as $model) {
            $class_no_ns = Tools::ucfirst($model) . self::GEN;
            $class_ns = '\\eci' . self::GEN . '\\' . $model;
            $class = class_exists($class_no_ns) ? $class_no_ns : $class_ns;
            $modelInstance = new $class();
            $modelInstance->createDatabase();
        }

        return true;
    }

    public function installGen()
    {
        $catalog = new Catalog(Context::getContext());

        $id_supplier = self::installGenSupplier();

        $genClass = 'Ec' . self::GEN;
        $gen_conf_raw = Catalog::getClassConstant($genClass, 'GEN_CONF', true);
        $gen_conf = is_array($gen_conf_raw) ? $gen_conf_raw : [];
        // here ON_DUPLICATE_KEY will create new AI with InnoDb
        $id = Db::getInstance()->getValue(
            'SELECT id
            FROM '._DB_PREFIX_.'eci_fournisseur
            WHERE name = "'.pSQL(self::GEN).'"'
        );
        if (!$id) {
            Db::getInstance()->insert(
                'eci_fournisseur',
                [
                    'cle' => pSQL($gen_conf['cle'] ?? md5(uniqid())),
                    'name' => pSQL(self::GEN),
                    'info' => pSQL($gen_conf['info'] ?? ''),
                    'info2' => pSQL($gen_conf['info2'] ?? ''),
                    'info3' => pSQL(Tools::getShopDomain()),
                    'info4' => pSQL($gen_conf['info4'] ?? ''),
                    'nbinfo' => (int) 5,
                    'perso' => (int) 1,
                    'id_manufacturer' => (int) $id_supplier,
                    'module_name' => pSQL('eci' . self::GEN),
                    'friendly_name' => pSQL($gen_conf['friendly_name'] ?? self::GEN)
                ]
            );
        } else {
            Db::getInstance()->update(
                'eci_fournisseur',
                [
                    'info' => pSQL($gen_conf['info'] ?? ''),
                    'info2' => pSQL($gen_conf['info2'] ?? ''),
                    'info3' => pSQL(Tools::getShopDomain()),
                    'info4' => pSQL($gen_conf['info4'] ?? ''),
                    'nbinfo' => (int) 5,
                    'perso' => (int) 1,
                    'id_manufacturer' => (int) $id_supplier,
                    'module_name' => pSQL('eci' . self::GEN),
                    'friendly_name' => pSQL($gen_conf['friendly_name'] ?? self::GEN)
                ],
                'id = '.(int)$id
            );
        }

        if (!$this->executeSQLFile(self::INSTALL_SQL_FILE, self::GEN)) {
            return false;
        }

        //install crons
        Ecicron::installCrons(self::GEN);

        //idem with carriers
        $catalog->setCarriers(self::GEN);

        return true;
    }

    public function getDefaultModuleHookList()
    {
        $defaultModuleHookList = [
            'actionOrderHistoryAddAfter',
            'actionOrderSlipAdd',
            'actionObjectProductDeleteAfter',
            'actionProductAttributeDelete',
            'actionObjectProductUpdateAfter',
            'actionProductUpdate',
            'actionObjectCategoryDeleteAfter',
            'displayBackOfficeHeader',
            'actionObjectCarrierUpdateAfter',
//            'actionObjectCarrierDeleteAfter', // marche pas sur ps 1.7.4.3 !
            'actionObject'.$this->name.'SuppcarrierUpdateAfter',
            'actionAdminProductsListingFieldsModifier',
            'actionProductGridDefinitionModifier',
            'actionProductGridQueryBuilderModifier',
            'actionCustomerGridDefinitionModifier',
            'actionCustomerGridQueryBuilderModifier',
            'actionObjectGroupDeleteAfter',
            'actionObjectCustomerDeleteAfter',
            'actionObjectAddressDeleteAfter',
//            'actionEcibigbuyObjectImportBefore', // à ajouter aux hooks dans le gen si besoin, paramètres ['type' => class of the object, 'object' => object itself]
//            'actionEcibigbuyObjectImportAfter', // à ajouter aux hooks dans le gen si besoin, paramètres ['type' => class of the object, 'object' => object itself]
        ];

        if (Tools::version_compare(_PS_VERSION_, '1.7.7', '<')) {
            $defaultModuleHookList[] = 'displayAdminOrder';
        }

        return $defaultModuleHookList;
    }

    public function installHooks()
    {
        //base hooks
        $module_hooks = $this->getDefaultModuleHookList();

        $genClass = 'Ec' . self::GEN;
        $gen_hooks_raw = Catalog::getClassConstant($genClass, 'HOOK_LIST', true);
        $gen_hooks = is_array($gen_hooks_raw) ? $gen_hooks_raw : [];

        $hooks_list = array_unique(array_merge($module_hooks, $gen_hooks));

        foreach ($hooks_list as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
            if ('actionAuthenticationBefore' === $hook) {
                $id_bugged_hook = Db::getInstance()->getValue('SELECT id_hook FROM ' . _DB_PREFIX_ . 'hook WHERE name = "actionbeforeauthentication"');
                if ($id_bugged_hook) {
                    Db::getInstance()->update(
                        'hook',
                        [
                            'name' => pSQL('actionAuthenticationBefore'),
                            'title' => pSQL('actionAuthenticationBefore')
                        ],
                        'id_hook = ' . (int) $id_bugged_hook
                    );
                }
            }
        }

        return true;
    }

    public function getMyHooks()
    {
        Cache::clean('hook_module_list');
        $allHookList = Hook::getHookModuleList();

        $myHooks = [];
        foreach ($allHookList as $id_hook => $modList) {
            foreach ($modList as $id_module => $data) {
                if ($this->id == $id_module) {
                    $myHooks[$id_hook] = $data['title'];
                }
            }
        }

        return $myHooks;
    }

    public function uninstallHooks()
    {
        $myHooks = $this->getMyHooks();

        $result = true;
        foreach (array_keys($myHooks) as $id_hook) {
            $result &= $this->unregisterHook($id_hook);
        }

        return $result;
    }

    public function uninstall()
    {
        $this->uninstallTabs();

        try {
            Suppcarrier::deleteAllSuppcarriers(self::GEN);
        } catch (Exception $e) {
            $this->_confirmations[] = 'The tables are probably not there';
        }

        // launch the module drop.sql only if it is the only connector in the base
        try {
            $unique_four = ((1 == Db::getInstance()->getValue('SELECT COUNT(*) FROM '._DB_PREFIX_.'eci_fournisseur')) && (1 == Db::getInstance()->getValue('SELECT COUNT(*) FROM '._DB_PREFIX_.'eci_fournisseur WHERE name = "'.pSQL(self::GEN).'"')));
        } catch (Exception $e) {
            $unique_four = true;
        }

        if (true === $unique_four) {
            try {
                $res = $this->executeSQLFile(self::UNINSTALL_SQL_FILE, self::GEN);
                $res &= $this->executeSQLFile(self::UNINSTALL_SQL_FILE);
            } catch (Exception $ex) {
                $res = false;
            }
            $this->uninstalModels();
        } else {
            Ecicron::deleteAllCrons(self::GEN);
            try {
                $res = $this->executeSQLFile(self::UNINSTALL_SQL_FILE, self::GEN);
            } catch (Exception $ex) {
                $res = false;
            }
        }

        $res = true;

        return $res && parent::uninstall();
    }

    public function uninstalModels()
    {
        foreach ($this->models as $model) {
            $class_no_ns = Tools::ucfirst($model) . self::GEN;
            $class_ns = '\\eci' . self::GEN . '\\' . $model;
            $class = class_exists($class_no_ns) ? $class_no_ns : $class_ns;
            $modelInstance = new $class();
            $modelInstance->dropDatabase();
        }

        return true;
    }

    public function executeSQLFile($file, $gen = '')
    {
        if (!$gen) {
            $path = dirname(__FILE__) . '/sql/';
        } else {
            $path = dirname(__FILE__) . '/gen/' . $gen . '/sql/';
        }

        $sqlFiles = glob($path . $file . '*');
        if (!$sqlFiles) {
            return false;
        }
        $sqlFile = reset($sqlFiles);
        $type = Tools::strtolower(pathinfo($sqlFile, PATHINFO_EXTENSION));

        $requests = [];
        if ('sql' === $type) {
            if (!$sql = Tools::file_get_contents($sqlFile)) {
                return false;
            }
            $sql = preg_split("/;\s*[\r\n]+/", str_replace(['MYSQL_ENGINE', 'PREFIX_'], ['InnoDB', _DB_PREFIX_], $sql));
            $requests = array_filter(array_map('trim', $sql));
        } elseif ('php' === $type) {
            require_once $sqlFile;
        } else {
            return false;
        }

        if (!empty($requests)) {
            foreach ($requests as $query) {
                if (true !== ($response = self::executeQuery($query))) {
                    $this->_postErrors[] = $response;
                    return false;
                }
            }
        } else {
            $this->_postErrors[] = 'No SQL requests found';
        }

        return true;
    }

    public static function executeQuery($query)
    {
        try {
            if (!Db::getInstance()->execute($query)) {
                if (!preg_match('/Duplicate/', Db::getInstance()->getMsgError()) &&
                    !preg_match('/Can\'t DROP/', Db::getInstance()->getMsgError()) &&
                    !preg_match('/Unknown column/', Db::getInstance()->getMsgError())) {
                    return Db::getInstance()->getMsgError() . ' ' . $query;
                }
            }
        } catch (Exception $e) {
            if (!preg_match('/Duplicate/', $e->getMessage()) &&
                !preg_match('/Can\'t DROP/', $e->getMessage()) &&
                !preg_match('/Unknown column/', $e->getMessage())) {
                return $e->getMessage() . ' ' . $query;
            }
        }

        return true;
    }

    public function verifMaintenance()
    {
        if (Configuration::get('PS_SHOP_ENABLE') == 0) {
            if (Configuration::get('PS_MAINTENANCE_IP') == false) {
                Configuration::updateGlobalValue('PS_MAINTENANCE_IP', Tools::getRemoteAddr());
            } else {
                if (!in_array(Tools::getRemoteAddr(), explode(',', Configuration::get('PS_MAINTENANCE_IP')))) {
                    Configuration::updateGlobalValue('PS_MAINTENANCE_IP', Configuration::get('PS_MAINTENANCE_IP') . ',' . Tools::getRemoteAddr());
                }
            }
        }
    }

    public function installModuleTab($tabClass, $tabName, $idTabParent, $active = 1, $icon = false)
    {
//        file_put_contents(_PS_ROOT_DIR_ . '/var/logs/test.log', json_encode(func_get_args()) . "\n", FILE_APPEND);
        $found = Db::getInstance()->getValue('SELECT Count(*) FROM ' . _DB_PREFIX_ . 'tab WHERE class_name = "' . pSQL($tabClass) . '"');
        if ($found) {
//            file_put_contents(_PS_ROOT_DIR_ . '/var/logs/test.log', 'On a déjà trouvé '.$tabClass.' '.$found.' fois' . "\n", FILE_APPEND);
            return false;
        }

        $tab = new Tab();

        $ml_name = EciTranslations::getInstance()->translate($tabName, get_class());
//        file_put_contents(_PS_ROOT_DIR_ . '/var/logs/test.log', json_encode($ml_name) . "\n", FILE_APPEND);
        $tab->name = $ml_name;

        $tab->class_name = $tabClass;
        $tab->module = $this->name;
        $tab->id_parent = $idTabParent;
        $tab->active = (bool) $active;
        if ($icon) {
            $tab->icon = $icon;
        }
        if (!$tab->save()) {
//            file_put_contents(_PS_ROOT_DIR_ . '/var/logs/test.log', 'KO' . "\n", FILE_APPEND);
            return false;
        }
//        file_put_contents(_PS_ROOT_DIR_ . '/var/logs/test.log', 'OK' . "\n", FILE_APPEND);

        return true;
    }

    public function actionHookToGen($hookName, $params)
    {
        $gen_class = 'Ec' . self::GEN;
        if (method_exists($gen_class, $hookName)) {
            $obj = Catalog::getGenClassStatic(self::GEN, Context::getContext()->shop->id);
            return $obj->{$hookName}($this, $params);
        }

        return true;
    }

    public function hookActionObjectCategoryDeleteAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (isset($params['object']->id_category)) {
            $id_category = $params['object']->id_category;
        } else {
            return false;
        }

        $liste_shops_brute = Category::getShopsByCategory($id_category);
        $liste_shops_cat = [];
        foreach ($liste_shops_brute as $shop) {
            $liste_shops_cat[] = $shop['id_shop'];
        }

        $liste_shops = Shop::getCompleteListOfShopsID();
        foreach ($liste_shops as $id_shop) {
            if (in_array($id_shop, $liste_shops_cat)) {
                continue;
            }
            Ecicategory::deleteMatchedPsCategory($id_category, $id_shop);
        }

        return $ret;
    }

    public function hookActionUpdateQuantity($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        //example : old modules wanted quantity updated in product table
//        $id_product = (int) $params['id_product'];
//        $total_qt = StockAvailable::getQuantityAvailableByProduct((int) $id_product);
//        $prod_qt = Db::getInstance()->getValue(
//            'SELECT quantity
//            FROM ' . _DB_PREFIX_ . 'product
//            WHERE id_product = ' . (int) $id_product
//        );
//        if ($total_qt != $prod_qt) {
//            Db::getInstance()->update(
//                'product',
//                ['quantity' => (int) $total_qt],
//                'id_product = ' . (int) $id_product
//            );
//        }

        return $ret;
    }

    public function hookActionObjectProductDeleteAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (Shop::getContext() == Shop::CONTEXT_SHOP || Shop::getContext() == Shop::CONTEXT_GROUP) {
            $ids_shop = Shop::getContextListShopID();
        } else {
            $ids_shop = false;
        }

        //delete id_product from table eci_product_shop, with info of shop if possible, anywhere if shop not specified
        Db::getInstance()->delete(
            'eci_product_shop',
            'id_product = ' . (int) $params['object']->id .
            ($ids_shop ? ' AND id_shop IN ("' . implode('","', $ids_shop) . '")' : '')
        );

        return $ret;
    }

    public function hookActionProductUpdate($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);
        $product = $params['product'];

//        //example update supplier_reference
//        if ('' === $params['product']->supplier_reference && '' !== $params['product']->reference) {
//            $params['product']->supplier_reference = $params['product']->reference;
//            $params['product']->save();
//        }

        //reset supplier_reference if unset by PS1.7.8+
        if (!empty(Context::getContext()->employee) && Validate::isLoadedObject($product)) {
            $supplier_reference = Catalog::getProductSupplierReference($product->id, 0, self::GEN);
            if ($supplier_reference) {
                $product->supplier_reference = $supplier_reference;
                Db::getInstance()->update(
                    'product',
                    ['supplier_reference' => pSQL($supplier_reference), ],
                    'id_product = ' . (int) $product->id
                );
            }
        }
        
        return $ret;
    }

    public function hookActionObjectProductUpdateAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (empty($params['cookie']->id_employee) || empty($params['object']->id)) {
            return;
        }
        $product = $params['object'];
        
        //reset supplier_reference if unset by PS1.7.8+
        if (empty($product->supplier_reference)) {
            $supplier_reference = Catalog::getProductSupplierReference($product->id, 0, self::GEN);
            if ($supplier_reference) {
                Db::getInstance()->update(
                    'product',
                    ['supplier_reference' => pSQL($supplier_reference)],
                    'id_product = ' . (int) $product->id
                );
            }
        }

        //update act_reasons for this product
        $id_shop = null;
        if (Shop::getContext() == Shop::CONTEXT_SHOP) {
            $context = Context::getContext();
            $id_shop = $context->shop->id;
        }
        if (empty(Catalog::getECIConfigValue('DISABLE_ACT_REASON', $id_shop, self::GEN))) {
            if (is_null($id_shop)) {
                Catalog::updateProductShopActReasonsAllShops($product->id, self::GEN, 'user', $product->active);
            } else {
                Catalog::updateProductShopActReasons($product->id, self::GEN, $id_shop, 'user', $product->active);
            }
        }

        return $ret;
    }

    public function hookActionProductAttributeDelete($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (empty($params['ec_import']) && (Shop::getContext() == Shop::CONTEXT_SHOP || Shop::getContext() == Shop::CONTEXT_GROUP)) {
            $ids_shop = Shop::getContextListShopID();
        } else {
            $ids_shop = false;
        }

        if (!$params['id_product'] || !$params['id_product_attribute']) {
            return;
        }

        //delete this combination from the eci_product_shop table for shops where it has been deleted (shop, shops, groups,...)
        Db::getInstance()->delete(
            'eci_product_shop',
            'id_product_attribute = ' . (int) $params['id_product_attribute'] .
            ($ids_shop ? ' AND id_shop IN ("' . implode('","', $ids_shop) . '")' : '')
        );

        return $ret;
    }

//    public function hookActionProductAttributeUpdate($params)
//    {
//        //example update supplier_reference
//        $combination = new Combination($params['id_product_attribute']);
//        if ('' === $combination->supplier_reference && '' !== $combination->reference) {
//            $combination->supplier_reference = $combination->reference;
//            $combination->update();
//        }
//        return;
//    }

    public function hookActionOrderHistoryAddAfter($params)
    {
        $id_order = $params['order_history']->id_order;
        $order = new Order($id_order);
        $ec_four = Catalog::getGenClassStatic(self::GEN, $order->id_shop);

        if (!Catalog::getOrderRegisteredCon($id_order, self::GEN)) {
            $send_order_to_gen_only = Catalog::getClassConstant($ec_four, 'SEND_ORDER_TO_GEN_ONLY') || !empty($ec_four->config['SEND_ORDER_TO_GEN_ONLY']);
            if ($send_order_to_gen_only || Catalog::getOrderSupplierImplication($id_order, self::GEN)) {
                Catalog::setOrderVisibleCon($id_order, self::GEN, true);
            } else {
                return;
            }
        }

        $send_order_auto_only_once = Catalog::getClassConstant($ec_four, 'SEND_ORDER_AUTO_ONLY_ONCE') || !empty($ec_four->config['SEND_ORDER_AUTO_ONLY_ONCE']);
        $visibility = Catalog::getOrderVisibilityCon($id_order, self::GEN);
        if ($send_order_auto_only_once && (0 == $visibility) && (false !== $visibility)) {
            return;
        }

        if (!empty($ec_four->config['IMPORT_AUTO']) &&
            isset($ec_four->config['IMPORT_OST']) &&
            is_array($ec_four->config['IMPORT_OST']) &&
            in_array($params['order_history']->id_order_state, $ec_four->config['IMPORT_OST'])) {
            $delay_orders = $ec_four->config['DELAY_ORDERS'] ?? 0;
            if ($delay_orders) {
                $url = $this->context->link->getModuleLink($this->name, 'ajax', ['majsel' => 28, 'idc' => $id_order, 'nbc' => $delay_orders, 'ec_token' => Eciinfo::getEciInfoToken()]);
                Catalog::followLink($url);
            } else {
                return Catalog::generateSynchroOrder($order);
            }
        }
    }

    public function hookActionOrderSlipAdd($params)
    {
        $catalog = new Catalog();
        $catalog->generateSynchroSlip($params['order']->reference);
    }

//    public function actionObjectOrderAddAfter($params)
//    {
//        //Catalog::logInfo(Catalog::logStart('orderadd'), var_export($params['object'], true));
//        // reference limited to 9 chars
//        $params['object']->reference = 'WEB' . Tools::substr('000000' . $params['object']->id, -6);
//        // change language and currency according to customer infos
//        $params['object']->id_lang = 1;
//        $params['object']->id_currency = 1;
//    }

    public function hookActionAdminProductsListingFieldsModifier(&$params)
    {
        if (version_compare(_PS_VERSION_, '1.7', '<')) {
            return;
        }
        $id_shop = $this->context->shop->id;
        
        if (Catalog::getECIConfigValue('CORRECT_BO_PRICES', $id_shop, self::GEN)) {
            $params['sql_table']['pas'] = [
                'table' => 'product_attribute_shop',
                'join' => 'LEFT JOIN',
                'on' => 'pas.`id_product` = p.`id_product` AND pas.`id_shop` = '.(int)$id_shop.' AND pas.`default_on` = 1',
            ];
            $params['sql_select']['price'] = [
                'select' => 'sa.price + IF(pas.price, pas.price, 0)',
                'filtering' => ' %s ',
            ];
        }
        
        if (Catalog::getECIConfigValue('SHOW_BO_MANUFACTURER', $id_shop, self::GEN)) {
            $params['sql_table']['manu'] = [
                'table' => 'manufacturer',
                'join' => 'LEFT JOIN',
                'on' => 'manu.`id_manufacturer` = p.`id_manufacturer`',
            ];
            $params['sql_select']['manufacturer'] = [
                'select' => 'manu.name',
                'filtering' => 'LIKE \'%%%s%%\'',
            ];
        }
        
        if (Catalog::getECIConfigValue('SHOW_BO_SUPPLIER', $id_shop, self::GEN)) {
            $params['sql_table']['supp'] = [
                'table' => 'supplier',
                'join' => 'LEFT JOIN',
                'on' => 'supp.`id_supplier` = p.`id_supplier`',
            ];
            $params['sql_select']['supplier'] = [
                'select' => 'supp.name',
                'filtering' => 'LIKE \'%%%s%%\'',
            ];
        }
    }

    public function hookActionProductGridDefinitionModifier(&$params)
    {
        if (version_compare(_PS_VERSION_, '1.7.5', '<')) {
            return;
        }
        $id_shop = $this->context->shop->id;
        
        if (Catalog::getECIConfigValue('SHOW_BO_MANUFACTURER', $id_shop, self::GEN)) {
            $definition = $params['definition'] ?? null;
            if (is_null($definition)) {
                return;
            }
            $columns = $definition->getColumns();
            $filters = $definition->getFilters();

            $column_found = false;
            foreach ($columns as $col) {
                if ('manufacturer' === $col->getName()) {
                    $column_found = true;
                }
            }

            if (!$column_found) {
                $column = (new PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn('manufacturer'))
                    ->setName('Manufacturer')
                    ->setOptions([
                        'field' => 'manufacturer',
                    ])
                ;
                $columns->addAfter('name_category', $column);

                $filter = (new PrestaShop\PrestaShop\Core\Grid\Filter\Filter('note', Symfony\Component\Form\Extension\Core\Type\TextType::class))
                    ->setAssociatedColumn('manufacturer')
                    ->setTypeOptions([
                        'required' => false,
                        'attr' => [
                            'placeholder' => $this->trans('Search manufacturer', [], 'Admin.Actions'),
                        ],
                    ])
                ;
                $filters->add($filter);
            }
        }
        
        if (Catalog::getECIConfigValue('SHOW_BO_SUPPLIER', $id_shop, self::GEN)) {
            $definition = $params['definition'] ?? null;
            if (is_null($definition)) {
                return;
            }
            $columns = $definition->getColumns();
            $filters = $definition->getFilters();

            $column_found = false;
            foreach ($columns as $col) {
                if ('supplier' === $col->getName()) {
                    $column_found = true;
                }
            }

            if (!$column_found) {
                $column = (new PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn('supplier'))
                    ->setName('Supplier')
                    ->setOptions([
                        'field' => 'supplier',
                    ])
                ;
                $columns->addAfter('name_category', $column);

                $filter = (new PrestaShop\PrestaShop\Core\Grid\Filter\Filter('note', Symfony\Component\Form\Extension\Core\Type\TextType::class))
                    ->setAssociatedColumn('supplier')
                    ->setTypeOptions([
                        'required' => false,
                        'attr' => [
                            'placeholder' => $this->trans('Search supplier', [], 'Admin.Actions'),
                        ],
                    ])
                ;
                $filters->add($filter);
            }
        }
    }

    public function hookActionProductGridQueryBuilderModifier(&$params)
    {
        if (version_compare(_PS_VERSION_, '1.7.5', '<')) {
            return;
        }
        $id_shop = $this->context->shop->id;
            
        if (Catalog::getECIConfigValue('SHOW_BO_MANUFACTURER', $id_shop, self::GEN)) {
            $searchQueryBuilder = $params['search_query_builder'] ?? null;
            $countQueryBuilder = $params['count_query_builder'] ?? null;
            $searchCriteria = $params['search_criteria'] ?? null;
            if (is_null($searchQueryBuilder) || is_null($countQueryBuilder)) {
                return;
            }

            $searchQueryBuilder->addSelect('manu.name');
            $countQueryBuilder->addSelect('manu.name');

            if (is_null($searchCriteria)) {
                return;
            }

            if ('manufacturer' === $searchCriteria->getOrderBy()) {
                $searchQueryBuilder->orderBy('manu.`name`', $searchCriteria->getOrderWay());
            }

            foreach ($searchCriteria->getFilters() as $filterName => $filterValue) {
                if ($filterName === 'manufacturer') {
//                    $searchQueryBuilder->andWhere("c.`note` LIKE :note"); //exact search
//                    $searchQueryBuilder->setParameter('note', $filterValue);
                    $searchQueryBuilder->andWhere('manu.`name` LIKE "%' . pSQL($filterValue) . '%"');
                }
            }
        }
        
        if (Catalog::getECIConfigValue('SHOW_BO_SUPPLIER', $id_shop, self::GEN)) {
            $searchQueryBuilder = $params['search_query_builder'] ?? null;
            $countQueryBuilder = $params['count_query_builder'] ?? null;
            $searchCriteria = $params['search_criteria'] ?? null;
            if (is_null($searchQueryBuilder) || is_null($countQueryBuilder)) {
                return;
            }

            $searchQueryBuilder->addSelect('supp.name');
            $countQueryBuilder->addSelect('supp.name');

            if (is_null($searchCriteria)) {
                return;
            }

            if ('supplier' === $searchCriteria->getOrderBy()) {
                $searchQueryBuilder->orderBy('supp.`name`', $searchCriteria->getOrderWay());
            }

            foreach ($searchCriteria->getFilters() as $filterName => $filterValue) {
                if ($filterName === 'supplier') {
//                    $searchQueryBuilder->andWhere("c.`note` LIKE :note"); //exact search
//                    $searchQueryBuilder->setParameter('note', $filterValue);
                    $searchQueryBuilder->andWhere('supp.`name` LIKE "%' . pSQL($filterValue) . '%"');
                }
            }
        }
    }

    public function hookActionCustomerGridDefinitionModifier(&$params)
    {
        if (version_compare(_PS_VERSION_, '1.7.5', '<')) {
            return;
        }
        
        if (Catalog::getClassConstant('Ec' . self::GEN, 'SHOW_CUSTOMER_NOTE')) {
            $definition = $params['definition'] ?? null;
            if (is_null($definition)) {
                return;
            }
            $columns = $definition->getColumns();
            $filters = $definition->getFilters();

            $column_found = false;
            foreach ($columns as $col) {
                if ('note' === $col->getName()) {
                    $column_found = true;
                }
            }

            if (!$column_found) {
                $column = (new PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn('note'))
                    ->setName('Code')
                    ->setOptions([
                        'field' => 'note',
                    ])
                ;
                $columns->addAfter('email', $column);

                $filter = (new PrestaShop\PrestaShop\Core\Grid\Filter\Filter('note', Symfony\Component\Form\Extension\Core\Type\TextType::class))
                    ->setAssociatedColumn('note')
                    ->setTypeOptions([
                        'required' => false,
                        'attr' => [
                            'placeholder' => $this->trans('Search code', [], 'Admin.Actions'),
                        ],
                    ])
                ;
                $filters->add($filter);
            }
        }
    }

    public function hookActionCustomerGridQueryBuilderModifier(&$params)
    {
        if (version_compare(_PS_VERSION_, '1.7.5', '<')) {
            return;
        }
            
        if (Catalog::getClassConstant('Ec' . self::GEN, 'SHOW_CUSTOMER_NOTE')) {
            $searchQueryBuilder = $params['search_query_builder'] ?? null;
            $countQueryBuilder = $params['count_query_builder'] ?? null;
            $searchCriteria = $params['search_criteria'] ?? null;
            if (is_null($searchQueryBuilder) || is_null($countQueryBuilder)) {
                return;
            }

            //find customer table alias
            $join_collection = $searchQueryBuilder->getQueryPart('join');
            $first_alias = '';
            $found_alias = '';
            foreach ($join_collection as $alias => $joins) {
                $first_alias = $first_alias ?: $alias;
                foreach ($joins as $join) {
                    if (_DB_PREFIX_.'customer' == $join['joinTable']) {
                        $found_alias = $join['joinAlias'];
                        break;
                    }
                }
            }
            $alias = $found_alias ?: $first_alias;            
            
            $searchQueryBuilder->addSelect($alias.'.note');
            $countQueryBuilder->addSelect($alias.'.note');

            if (is_null($searchCriteria)) {
                return;
            }

            if ('note' === $searchCriteria->getOrderBy()) {
                $searchQueryBuilder->orderBy($alias.'.`note`', $searchCriteria->getOrderWay());
            }

            foreach ($searchCriteria->getFilters() as $filterName => $filterValue) {
                if ($filterName === 'note') {
//                    $searchQueryBuilder->andWhere("$alias.`note` LIKE :note"); //exact search
//                    $searchQueryBuilder->setParameter('note', $filterValue);
                    $searchQueryBuilder->andWhere($alias.'.`note` LIKE "%' . pSQL($filterValue) . '%"');
                }
            }
        }
    }

    public function hookActionObjectGroupDeleteAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (!empty($params['object']->id)) {
            $id_group = $params['object']->id;
        } else {
            return false;
        }

        $ret &= Ecigroup::deleteGroupId($id_group);
        $ret &= Ecicrossid::deleteByIdPs($id_group, 'Group');

        return $ret;
    }

    public function hookActionObjectCustomerDeleteAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (!empty($params['object']->id)) {
            $id_customer = $params['object']->id;
        } else {
            return false;
        }

        $ret &= Ecicustomer::deleteCustomerId($id_customer);
        $ret &= Ecicrossid::deleteByIdPs($id_customer, 'Customer');

        return $ret;
    }

    public function hookActionObjectAddressDeleteAfter($params)
    {
        $ret = $this->actionHookToGen(__FUNCTION__, $params);

        if (!empty($params['object']->id)) {
            $id_address = $params['object']->id;
        } else {
            return false;
        }

        $ret &= Eciaddress::deleteAddressId($id_address);
        $ret &= Ecicrossid::deleteByIdPs($id_address, 'Address');

        return $ret;
    }

    public function controleLicence()
    {
        return true;
    }

    public function getListKey()
    {
        $kk = [];
        $lstK = Db::getInstance()->executeS(
            'SELECT `cle`
            FROM `' . _DB_PREFIX_ . 'eci_fournisseur`
            WHERE perso = 1'
        );
        foreach ($lstK as $k) {
            $kk[] = $k['cle'];
        }
        if (count($kk) > 0) {
            return implode(',', $kk);
        } else {
            return;
        }
    }

    public function secureDomain()
    {
        return true;
    }

    public function getObjCatalog(Context $context = null)
    {
        if (is_null($context)) {
            $context = Context::getContext();
        }

        return new Catalog($context);
    }

    public function hookActionObjectCarrierUpdateAfter($params)
    {
        if (empty($params['object']->id_reference)) {
            return;
        }

        $carrier = Carrier::getCarrierByReference($params['object']->id_reference);

        $suppcarrier = Suppcarrier::getSuppcarrierByCarrierReference($params['object']->id_reference, $params['object']->deleted);
        if (!$suppcarrier || self::GEN != $suppcarrier['fournisseur']) {
            return;
        }

        $t_upd = [
            'active' => (int) $carrier->active,
        ];
        if (!empty($carrier->id)) {
            $t_upd['id_carrier'] = (int) $carrier->id;
        }
        Db::getInstance()->update(
            'eci_suppcarrier',
            $t_upd,
            'id_suppcarrier = ' . (int) $suppcarrier['id_suppcarrier']
        );
    }

    public function hookActionObjectEcibigbuySuppcarrierUpdateAfter($params)
    {
        $suppcarrier = $params['object'];
        $carrier = new Carrier($suppcarrier->id_carrier);

        if ($carrier->deleted || !Validate::isLoadedObject($carrier)) {
            $sc = (array) $suppcarrier;
            $suppcarrier->delete();
            Catalog::registerCarrier($sc, self::GEN);
        } elseif ($suppcarrier->active != $carrier->active) {
            $carrier->active = $suppcarrier->active;
            $carrier->update();
        }
    }

    public function getOrderShippingCost($cart, $shipping_cost)
    {
        return $this->getPackageShippingCost($cart, $shipping_cost, $cart->getProducts());
    }

    public function getOrderShippingCostExternal($cart)
    {
        return $this->getPackageShippingCost($cart, 0, $cart->getProducts());
    }

    public function getPackageShippingCost($cart, $shipping_cost, $products)
    {
        //set_time_limit(0);
        //$logger = Catalog::logStart('shippingcost');
        //$backtrace = array_map(function($e){return [(isset($e['class'])?$e['class']:'class') => $e['function']];}, debug_backtrace(2));
        //$now = microtime(true);
        //$logger->logInfo('cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' in at '.date('H:i:s'));
        //file_put_contents(dirname(__FILE__).'/log/gpsc'.$this->id_carrier.'.log', 'new call : '.var_export($backtrace, true)."\n", FILE_APPEND);

        //give up if in the customer controller
        $controller = isset(Context::getContext()->controller->controller_name) ? Context::getContext()->controller->controller_name : false;
        if ($controller && 'AdminCustomers' === $controller) {
            return false;
        }

        //give up if the cart is in a valid order or carrier not from this module
        if (!$this->active ||
            0 == count($products) ||
            ($cart->id_carrier &&
            ($cart->id_carrier == $this->id_carrier) && (
                (bool)Db::getInstance()->getValue('SELECT valid FROM ' . _DB_PREFIX_ . 'orders WHERE id_cart = '.(int)$cart->id) ||
                $this->name !== Db::getInstance()->getValue('SELECT external_module_name FROM ' . _DB_PREFIX_ . 'carrier WHERE id_carrier = '.(int)$cart->id_carrier)
            ))) {
            return false;
        }

        //verify customer has address
        if (!Customer::customerHasAddress($cart->id_customer, $cart->id_address_delivery)) {
            //$logger->logInfo('cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' out1 at '.date('H:i:s'));
            return false;
        }

        //verify supplier handles this carrier
        $suppcarrier = Suppcarrier::getSuppcarrierByIdCarrier($this->id_carrier);
        if (!$suppcarrier || $suppcarrier['fournisseur'] !== self::GEN) {
            //Catalog::logInfo($logger, 'cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' out2 at '.date('H:i:s'));
            return false;
        }

        $t_cache_key = [
            'header' => [
                'gen' => self::GEN,
                'id_cart' => $cart->id,
                'id_currency' => $cart->id_currency,
                'id_address_delivery' => $cart->id_address_delivery,
            ],
            'supplier_key' => [$suppcarrier['supplier_key']],
        ];
        foreach ($products as $product) {
            $t_cache_key['products'][] = $product['id_product'];
            $t_cache_key['products'][] = $product['id_product_attribute'];
            $t_cache_key['products'][] = $product['cart_quantity'];
        }
        $cache_key = implode('_', array_map('implode', array_fill(0, count($t_cache_key), '_'), $t_cache_key));
        if (Ecicache::isStored($cache_key)) {
            $shippingCost = Ecicache::retrieve($cache_key);
            //Catalog::logInfo($logger, 'cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' out3 at '.date('H:i:s ').var_export($shippingCost, true));
            return $shippingCost;
        }

        //ask to gen, it'll better set shipping costs for all its carriers
        //Catalog::logInfo($logger, 'cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' at '.date('H:i:s ') .'will ask to gen');
        $genClass = 'Ec' . self::GEN;
        $genInstance = new $genClass($cart->id_shop);
        $response = $genInstance->getPackageShippingCost($cart, $shipping_cost, $products, $suppcarrier, $t_cache_key);
        //Catalog::logInfo($logger, 'cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' at '.date('H:i:s ') .'we have response from gen');

        if (!Ecicache::isStored($cache_key)) {
            Ecicache::store($cache_key, $response);
        }

        $shippingCost = Ecicache::retrieve($cache_key);
        //Catalog::logInfo($logger, 'cust'.$cart->id_customer.' cart'.$cart->id.' carr'.$this->id_carrier.' at'.$now.' out4 at '.date('H:i:s ').var_export($shippingCost, true));
        return $shippingCost;
    }
}
