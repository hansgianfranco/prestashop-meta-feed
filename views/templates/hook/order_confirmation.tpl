<!-- Meta Pixel Purchase Event -->
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function() {
    if (typeof fbq !== 'undefined') {
        fbq('track', 'Purchase', {
            content_ids: {$pixel_content_ids nofilter},
            content_type: 'product',
            value: {$pixel_value},
            currency: '{$pixel_currency|escape:'htmlall':'UTF-8'}'
        }, {
            eventID: '{$pixel_event_id|escape:'htmlall':'UTF-8'}'
        });
    }
});
</script>
