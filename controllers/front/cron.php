<?php
/**
 * 2007-2024 PrestaShop
 */

class StocksyncCronModuleFrontController extends ModuleFrontController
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

        $this->generatePhysicalXml();
    }

    private function generatePhysicalXml()
    {
        // Limpiar buffer por si hay salidas previas
        if (ob_get_length() > 0) {
            ob_clean();
        }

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

        $file_path = dirname(__FILE__) . '/../../feed.xml';
        
        $xml = new XMLWriter();
        $xml->openURI($file_path);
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
        $count = 0;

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

            if (isset($processed_ids[$item_id])) {
                continue;
            }
            $processed_ids[$item_id] = true;

            $price = Product::getPriceStatic($id_product, true, $id_product_attribute > 0 ? $id_product_attribute : null, 2);
            $price_str = number_format($price, 2, '.', '') . ' ' . $currency->iso_code;

            $link = $this->context->link->getProductLink($id_product, $p['link_rewrite'], null, null, $id_lang, $id_shop, $id_product_attribute);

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
                continue;
            }

            $condition = !empty($p['condition']) ? $p['condition'] : 'new';
            $brand = !empty($p['brand_name']) ? $p['brand_name'] : $this->context->shop->name;

            $description = trim(strip_tags($p['description_short']));
            if (empty($description)) {
                $description = $p['name'];
            }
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

            $count++;

            if (count($processed_ids) % 500 == 0) {
                $xml->flush(true);
            }
        }

        $xml->endElement(); // channel
        $xml->endElement(); // rss
        
        $xml->flush(true);
        Configuration::updateValue('STOCKSYNC_LAST_SYNC', date('Y-m-d H:i:s'));
        Configuration::updateValue('STOCKSYNC_PRODUCT_COUNT', $count);
        
        die('Cron ejecutado con éxito. Productos: ' . $count);
    }
}
