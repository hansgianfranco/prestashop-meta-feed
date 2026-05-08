<?php
/**
 * 2007-2024 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * Custom Meta Feed
 * 
 * @author    Franco Caballero <francocaballero.dev>
 * @link      https://francocaballero.dev
 * @link      https://github.com/hansgianfranco
 * @version   1.0.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Stocksync extends Module
{
    public function __construct()
    {
        $this->name = 'stocksync';
        $this->tab = 'seo';
        $this->version = '1.0.0';
        $this->author = 'Franco Caballero';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7',
            'max' => _PS_VERSION_
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('StockSync - Meta Catalog & Pixel');
        $this->description = $this->l('Genera feed XML para Meta Commerce Manager y sincroniza el catálogo con stock real.');
        $this->confirmUninstall = $this->l('¿Estás seguro de querer desinstalar este módulo?');
    }

    public function install()
    {
        Configuration::updateValue('STOCKSYNC_TOKEN', Tools::passwdGen(16));
        Configuration::updateValue('STOCKSYNC_OUT_OF_STOCK', 0);
        Configuration::updateValue('STOCKSYNC_PIXEL_ID', '');
        Configuration::updateValue('STOCKSYNC_CAPI_TOKEN', '');
        Configuration::updateValue('STOCKSYNC_EXCLUDED_CATS', '');
        Configuration::updateValue('STOCKSYNC_USE_CACHE', 0);
        Configuration::updateValue('STOCKSYNC_LAST_SYNC', 'Nunca');
        Configuration::updateValue('STOCKSYNC_PRODUCT_COUNT', 0);
        
        return parent::install() && 
            $this->registerHook('displayHeader') &&
            $this->registerHook('displayFooter') &&
            $this->registerHook('displayOrderConfirmation');
    }

    public function uninstall()
    {
        Configuration::deleteByName('STOCKSYNC_TOKEN');
        Configuration::deleteByName('STOCKSYNC_OUT_OF_STOCK');
        Configuration::deleteByName('STOCKSYNC_PIXEL_ID');
        Configuration::deleteByName('STOCKSYNC_CAPI_TOKEN');
        Configuration::deleteByName('STOCKSYNC_EXCLUDED_CATS');
        Configuration::deleteByName('STOCKSYNC_USE_CACHE');
        Configuration::deleteByName('STOCKSYNC_LAST_SYNC');
        Configuration::deleteByName('STOCKSYNC_PRODUCT_COUNT');

        return parent::uninstall();
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitStocksync')) {
            Configuration::updateValue('STOCKSYNC_TOKEN', Tools::getValue('STOCKSYNC_TOKEN'));
            Configuration::updateValue('STOCKSYNC_PIXEL_ID', Tools::getValue('STOCKSYNC_PIXEL_ID'));
            Configuration::updateValue('STOCKSYNC_CAPI_TOKEN', Tools::getValue('STOCKSYNC_CAPI_TOKEN'));
            Configuration::updateValue('STOCKSYNC_EXCLUDED_CATS', Tools::getValue('STOCKSYNC_EXCLUDED_CATS'));
            Configuration::updateValue('STOCKSYNC_OUT_OF_STOCK', (int)Tools::getValue('STOCKSYNC_OUT_OF_STOCK'));
            Configuration::updateValue('STOCKSYNC_USE_CACHE', (int)Tools::getValue('STOCKSYNC_USE_CACHE'));
            
            $output .= $this->displayConfirmation($this->l('Configuración actualizada correctamente.'));
        }

        return $output . $this->displayForm();
    }

    public function displayForm()
    {
        $token = Configuration::get('STOCKSYNC_TOKEN');
        $feed_url = $this->context->link->getModuleLink($this->name, 'feed', ['token' => $token]);
        $cron_url = $this->context->link->getModuleLink($this->name, 'cron', ['token' => $token]);
        
        $last_sync = Configuration::get('STOCKSYNC_LAST_SYNC');
        $product_count = Configuration::get('STOCKSYNC_PRODUCT_COUNT');

        $html_desc = $this->l('URL de tu Feed (Meta Commerce Manager): ') . '<br><strong><a href="'.$feed_url.'" target="_blank">' . $feed_url . '</a></strong><br><br>';
        $html_desc .= $this->l('URL para Tarea Cron (Caché): ') . '<br><strong>' . $cron_url . '</strong><br><br>';
        $html_desc .= '<b>Diagnóstico:</b> Última Sincronización: '.$last_sync.' | Productos exportados: '.$product_count;

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Configuración Avanzada'),
                    'icon' => 'icon-cogs',
                ],
                'description' => $html_desc,
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('Token de Seguridad'),
                        'name' => 'STOCKSYNC_TOKEN',
                        'desc' => $this->l('Token obligatorio para proteger el feed y el cron.'),
                        'required' => true
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Meta Pixel ID'),
                        'name' => 'STOCKSYNC_PIXEL_ID',
                        'desc' => $this->l('Ingresa el ID de tu Pixel de Meta.')
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Conversions API Token'),
                        'name' => 'STOCKSYNC_CAPI_TOKEN',
                        'desc' => $this->l('Token de acceso a la API de Conversiones de Meta (Recomendado para iOS14+).')
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Excluir Categorías'),
                        'name' => 'STOCKSYNC_EXCLUDED_CATS',
                        'desc' => $this->l('IDs de categorías a excluir separados por coma (Ej: 3,4,8).')
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Usar Caché de Feed (Recomendado catálogos grandes)'),
                        'name' => 'STOCKSYNC_USE_CACHE',
                        'desc' => $this->l('Si se activa, el feed servirá el archivo generado por el Cron.'),
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Sí')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Incluir productos sin stock'),
                        'name' => 'STOCKSYNC_OUT_OF_STOCK',
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Sí')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Guardar'),
                    'class' => 'btn btn-default pull-right'
                ]
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $lang = new Language((int)Configuration::get('PS_LANG_DEFAULT'));
        $helper->default_form_language = $lang->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') ? Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') : 0;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitStocksync';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        
        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFieldsValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function getConfigFieldsValues()
    {
        return [
            'STOCKSYNC_TOKEN' => Tools::getValue('STOCKSYNC_TOKEN', Configuration::get('STOCKSYNC_TOKEN')),
            'STOCKSYNC_PIXEL_ID' => Tools::getValue('STOCKSYNC_PIXEL_ID', Configuration::get('STOCKSYNC_PIXEL_ID')),
            'STOCKSYNC_CAPI_TOKEN' => Tools::getValue('STOCKSYNC_CAPI_TOKEN', Configuration::get('STOCKSYNC_CAPI_TOKEN')),
            'STOCKSYNC_EXCLUDED_CATS' => Tools::getValue('STOCKSYNC_EXCLUDED_CATS', Configuration::get('STOCKSYNC_EXCLUDED_CATS')),
            'STOCKSYNC_USE_CACHE' => Tools::getValue('STOCKSYNC_USE_CACHE', Configuration::get('STOCKSYNC_USE_CACHE')),
            'STOCKSYNC_OUT_OF_STOCK' => Tools::getValue('STOCKSYNC_OUT_OF_STOCK', Configuration::get('STOCKSYNC_OUT_OF_STOCK')),
        ];
    }

    public function hookDisplayHeader($params)
    {
        $pixel_id = Configuration::get('STOCKSYNC_PIXEL_ID');
        if (!empty($pixel_id)) {
            $this->context->smarty->assign([
                'pixel_id' => $pixel_id
            ]);
            return $this->display(__FILE__, 'views/templates/hook/header.tpl');
        }
        return '';
    }

    public function hookDisplayFooter($params)
    {
        $pixel_id = Configuration::get('STOCKSYNC_PIXEL_ID');
        if (!empty($pixel_id)) {
            return $this->display(__FILE__, 'views/templates/hook/footer.tpl');
        }
        return '';
    }

    public function hookDisplayOrderConfirmation($params)
    {
        $pixel_id = Configuration::get('STOCKSYNC_PIXEL_ID');
        if (empty($pixel_id) || empty($params['order'])) {
            return '';
        }

        $order = $params['order'];
        $products = $order->getProducts();
        
        $content_ids = [];
        foreach ($products as $product) {
            $id = $product['product_id'];
            if (!empty($product['product_attribute_id'])) {
                $id .= '-' . $product['product_attribute_id'];
            }
            $content_ids[] = $id;
        }

        $currency = new Currency($order->id_currency);
        $event_id = 'ORDER_' . $order->id;
        $value = (float)$order->total_paid_tax_incl;

        $this->context->smarty->assign([
            'pixel_content_ids' => json_encode($content_ids),
            'pixel_value' => $value,
            'pixel_currency' => $currency->iso_code,
            'pixel_event_id' => $event_id
        ]);

        // CAPI Server-Side Purchase Event
        $this->sendCAPIEvent('Purchase', [
            'value' => $value,
            'currency' => $currency->iso_code,
            'content_ids' => $content_ids,
            'content_type' => 'product'
        ], [
            'em' => hash('sha256', strtolower(trim($this->context->customer->email))),
            'ph' => empty($this->context->customer->phone) ? '' : hash('sha256', preg_replace('/[^0-9]/', '', $this->context->customer->phone))
        ], $event_id);

        return $this->display(__FILE__, 'views/templates/hook/order_confirmation.tpl');
    }

    public function sendCAPIEvent($event_name, $custom_data, $user_data, $event_id)
    {
        $pixel_id = Configuration::get('STOCKSYNC_PIXEL_ID');
        $token = Configuration::get('STOCKSYNC_CAPI_TOKEN');
        if (empty($pixel_id) || empty($token)) {
            return false;
        }

        $url = "https://graph.facebook.com/v18.0/{$pixel_id}/events";
        
        // Enrichment
        if (!isset($user_data['client_ip_address'])) {
            $user_data['client_ip_address'] = Tools::getRemoteAddr();
        }
        if (!isset($user_data['client_user_agent']) && isset($_SERVER['HTTP_USER_AGENT'])) {
            $user_data['client_user_agent'] = $_SERVER['HTTP_USER_AGENT'];
        }
        if (isset($_COOKIE['_fbp']) && !isset($user_data['fbp'])) {
            $user_data['fbp'] = $_COOKIE['_fbp'];
        }
        if (isset($_COOKIE['_fbc']) && !isset($user_data['fbc'])) {
            $user_data['fbc'] = $_COOKIE['_fbc'];
        }

        $data = [
            'data' => [
                [
                    'event_name' => $event_name,
                    'event_time' => time(),
                    'action_source' => 'website',
                    'event_id' => $event_id,
                    'user_data' => $user_data,
                    'custom_data' => $custom_data
                ]
            ],
            'access_token' => $token
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response) {
            $this->logEvent('CAPI_' . $event_name, $response);
        } else {
            $this->logEvent('CAPI_ERROR_' . $event_name, $error);
        }

        return $response;
    }

    public function logEvent($type, $msg)
    {
        $log_file = dirname(__FILE__) . '/logs.txt';
        $date = date('Y-m-d H:i:s');
        @file_put_contents($log_file, "[$date][$type] $msg\n", FILE_APPEND);
    }
}
