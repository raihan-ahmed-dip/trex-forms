jQuery(document).ready(function($){
    $('#trex-add-field').on('click', function(){
        var $table = $('#trex-form-fields-table');
        var $newRow = $table.find('tr.template').clone();
        $newRow.removeClass('template').show();
        var index = $table.find('tr.trex-field-row').length - 1;
        $newRow.find('input[type="checkbox"]').attr('name', 'field_required['+ index +']');
        $table.append($newRow);
    });

    $(document).on('click', '.trex-remove-field', function(){
        $(this).closest('tr').remove();
    });

    $('input[name="trex_enable_captcha"]').on('change', function(){
        if($(this).is(':checked')){
            $('#trex-recaptcha-keys').show();
        } else {
            $('#trex-recaptcha-keys').hide();
        }
    });
});