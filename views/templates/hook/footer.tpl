<!-- Meta Pixel JS Events -->
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function() {
    if (typeof prestashop !== 'undefined' && typeof fbq !== 'undefined') {
        
        // 1. ViewContent (Solo en página de producto)
        if (prestashop.page.page_name === 'product' && typeof prestashop.product !== 'undefined') {
            var product = prestashop.product;
            var content_id = product.id_product;
            if (product.id_product_attribute > 0) {
                content_id = product.id_product + '-' + product.id_product_attribute;
            }
            fbq('track', 'ViewContent', {
                content_ids: [content_id],
                content_type: 'product',
                value: product.price_amount,
                currency: prestashop.currency.iso_code
            });
        }
        
        // 2. AddToCart (Escuchando evento de PrestaShop 1.7)
        prestashop.on('updateCart', function (event) {
            if (event && event.reason) {
                var added_id = event.reason.idProduct;
                if (event.reason.idProductAttribute > 0) {
                    added_id += '-' + event.reason.idProductAttribute;
                }
                
                // Track AddToCart con el ID que coincida con el feed XML
                fbq('track', 'AddToCart', {
                    content_ids: [added_id],
                    content_type: 'product',
                    currency: prestashop.currency.iso_code
                });
            }
        });

    }
});
</script>
