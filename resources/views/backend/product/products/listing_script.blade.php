@include('seller.product.products.partials.food_form_script')
@include('seller.product.products.partials.service_form_script')
<script>
    $(function () {
        function updateAdminListingFields() {
            var type = $('#admin-listing-type').val();
            var form = $('#admin-listing-type').closest('form');
            form.find('[data-admin-listing-disabled]').prop('disabled', false).removeAttr('data-admin-listing-disabled');
            ['food', 'service'].forEach(function (kind) {
                var group = $('#admin-' + kind + '-fields');
                group.toggle(type === kind);
                group.find(':input').prop('disabled', type !== kind);
            });
            var selected = $('#admin-' + type + '-fields');
            selected.find(':input[name]').each(function () {
                var name = this.name;
                form.find(':input[name]').filter(function () {
                    return this.name === name && !$(this).closest('#admin-food-fields, #admin-service-fields').length && !this.disabled;
                }).prop('disabled', true).attr('data-admin-listing-disabled', '1');
            });
            if (type === 'food') toggleFoodStockFields();
        }
        $('#admin-listing-type').on('change', updateAdminListingFields);
        $('#admin-listing-type').closest('form').on('submit', updateAdminListingFields);
        updateAdminListingFields();
    });
</script>
