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
 */

class StocksyncFeedModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        parent::init();
        
        $token = Tools::getValue('token');
        $valid_token = Configuration::get('STOCKSYNC_TOKEN');
        
        if (empty($token) || $token !== $valid_token) {
            header('HTTP/1.0 403 Forbidden');
            echo "Invalid or missing token";
            exit;
        }

        $this->generateXml();
    }

    private function generateXml()
    {
        $use_cache = (bool) Configuration::get('STOCKSYNC_USE_CACHE');
        $file_path = dirname(__FILE__) . '/../../feed.xml';
        
        if ($use_cache && file_exists($file_path)) {
            // Limpiar buffer
            if (ob_get_length() > 0) {
                ob_clean();
            }
            header('Content-Type: application/xml; charset=utf-8');
            readfile($file_path);
            exit;
        }

        // Limpiar buffer por si hay salidas previas
        if (ob_get_length() > 0) {
            ob_clean();
        }

        header('Content-Type: application/xml; charset=utf-8');
        
        $id_lang = (int) $this->context->language->id;
        $id_shop = (int) $this->context->shop->id;
        $include_out_of_stock = (bool) Configuration::get('STOCKSYNC_OUT_OF_STOCK');
        $currency = $this->context->currency;
        $excluded_cats = Configuration::get('STOCKSYNC_EXCLUDED_CATS');
        $cat_condition = '';
        if (!empty($excluded_cats)) {
            $cat_ids = array_filter(array_map('intval', explode(',', $excluded_cats)));
            if (!empty($cat_ids)) {
                $cat_condition = ' AND p.id_category_default NOT IN ('.implode(',', $cat_ids).')';
            }
        }
        
        // Consulta SQL optimizada para evitar instanciar "new Product()" masivamente
        $sql = 'SELECT 
            p.id_product,
            IFNULL(pa.id_product_attribute, 0) as id_product_attribute,
            pl.name,
            pl.description_short,
            pl.link_rewrite,
            p.condition,
            m.name AS brand_name,
            sa.quantity
        FROM `'._DB_PREFIX_.'product` p
        INNER JOIN `'._DB_PREFIX_.'product_shop` ps ON (p.id_product = ps.id_product AND ps.id_shop = '.(int)$id_shop.')
        LEFT JOIN `'._DB_PREFIX_.'product_lang` pl ON (p.id_product = pl.id_product AND pl.id_shop = '.(int)$id_shop.' AND pl.id_lang = '.(int)$id_lang.')
        LEFT JOIN `'._DB_PREFIX_.'product_attribute` pa ON (p.id_product = pa.id_product)
        LEFT JOIN `'._DB_PREFIX_.'stock_available` sa ON (p.id_product = sa.id_product AND sa.id_product_attribute = IFNULL(pa.id_product_attribute, 0) AND sa.id_shop = '.(int)$id_shop.')
        LEFT JOIN `'._DB_PREFIX_.'manufacturer` m ON (p.id_manufacturer = m.id_manufacturer)
        WHERE p.active = 1 AND ps.active = 1' . $cat_condition;

        $products = Db::getInstance()->executeS($sql);

        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        
        $xml->startElement('rss');
        $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $xml->writeAttribute('version', '2.0');
        
        $xml->startElement('channel');
        $xml->writeElement('title', $this->context->shop->name . ' - Meta Catalog');
        $xml->writeElement('link', $this->context->link->getBaseLink());
        $xml->writeElement('description', 'Catálogo de productos de ' . $this->context->shop->name);

        $processed_ids = [];

        foreach ($products as $p) {
            $id_product = (int)$p['id_product'];
            $id_product_attribute = (int)$p['id_product_attribute'];
            $qty = (int)$p['quantity'];
            
            if (!$include_out_of_stock && $qty <= 0) {
                continue;
            }

            $availability = ($qty > 0) ? 'in stock' : 'out of stock';
            
            $item_id = $id_product;
            if ($id_product_attribute > 0) {
                $item_id = $id_product . '-' . $id_product_attribute;
            }

            // Evitar duplicados por si acaso
            if (isset($processed_ids[$item_id])) {
                continue;
            }
            $processed_ids[$item_id] = true;

            // Obtener precio estático con impuestos y descuentos (más rápido que new Product)
            $price = Product::getPriceStatic($id_product, true, $id_product_attribute > 0 ? $id_product_attribute : null, 2);
            $price_str = number_format($price, 2, '.', '') . ' ' . $currency->iso_code;

            $link = $this->context->link->getProductLink($id_product, $p['link_rewrite'], null, null, $id_lang, $id_shop, $id_product_attribute);

            // Obtener Imagen Principal o de Atributo
            $id_image = 0;
            if ($id_product_attribute > 0) {
                $image_attr = Image::getBestImageAttribute($id_shop, $id_lang, $id_product, $id_product_attribute);
                if (isset($image_attr['id_image'])) {
                    $id_image = $image_attr['id_image'];
                }
            }
            if (!$id_image) {
                $cover = Image::getCover($id_product);
                if (isset($cover['id_image'])) {
                    $id_image = $cover['id_image'];
                }
            }
            
            $image_link = '';
            if ($id_image) {
                $image_link = $this->context->link->getImageLink($p['link_rewrite'], $id_product . '-' . $id_image, 'large_default');
                if (strpos($image_link, 'http') === false) {
                    $image_link = (Configuration::get('PS_SSL_ENABLED') ? 'https://' : 'http://') . $image_link;
                }
            }
            
            if (empty($image_link)) {
                continue; // Excluir productos sin imagen
            }


            $condition = !empty($p['condition']) ? $p['condition'] : 'new';
            $brand = !empty($p['brand_name']) ? $p['brand_name'] : $this->context->shop->name;

            $description = trim(strip_tags($p['description_short']));
            if (empty($description)) {
                $description = $p['name'];
            }
            // Eliminar caracteres no imprimibles que podrían romper el XML
            $description = preg_replace('/[\x00-\x1F\x7F]/u', '', $description);

            $xml->startElement('item');
            
            $xml->writeElement('g:id', $item_id);
            $xml->writeElement('g:title', $p['name']);
            $xml->writeElement('g:description', $description);
            $xml->writeElement('g:availability', $availability);
            $xml->writeElement('g:price', $price_str);
            $xml->writeElement('g:condition', $condition);
            $xml->writeElement('g:link', $link);
            
            if ($image_link) {
                $xml->writeElement('g:image_link', $image_link);
            }
            
            $xml->writeElement('g:brand', $brand);
            
            $xml->endElement(); // item

            if (count($processed_ids) % 500 == 0) {
                echo $xml->flush(true);
            }
        }

        $xml->endElement(); // channel
        $xml->endElement(); // rss
        
        echo $xml->flush(true);
        exit;
    }
}
