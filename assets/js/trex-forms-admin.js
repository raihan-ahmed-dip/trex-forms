jQuery(document).ready(function($){
    $('#trex-add-field').on('click', function(){
        var $table = $('#trex-form-fields-table');
        var $newRow = $table.find('tr.template').clone();
        $newRow.removeClass('template').show();
        $table.append($newRow);
    });

    $(document).on('click', '.trex-remove-field', function(){
        $(this).closest('tr').remove();
    });

    // Show/hide Options textarea based on type
    function toggleOptions($select){
        var val = $select.val();
        var $row = $select.closest('tr');
        var $opts = $row.find('.trex-field-options-textarea');
        if (val === 'select' || val === 'select_search' || val === 'radio' || val === 'checkbox') {
            $opts.show();
        } else {
            $opts.hide();
        }
    }

    $(document).on('change', '.trex-field-type-select', function(){
        toggleOptions($(this));
    });
    $('.trex-field-type-select').each(function(){ toggleOptions($(this)); });

    // Captcha settings visibility
    $('input[name="trex_enable_captcha"]').on('change', function(){
        if($(this).is(':checked')) $('#trex-recaptcha-settings').show();
        else $('#trex-recaptcha-settings').hide();
    });

    $('#trex_captcha_type').on('change', function(){
        if($(this).val() === 'v3') $('#trex-v3-threshold').show();
        else $('#trex-v3-threshold').hide();
    }).trigger('change');
});