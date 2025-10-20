(function($){
  function initTrexSelect2(){
    if (!$.fn.select2) return;
    $('.trex-select2').each(function(){
      var $el = $(this);
      // Prevent double-init
      if ($el.data('select2')) return;
      var placeholder = $el.attr('data-placeholder') || '';
      $el.select2({
        width: '100%',
        placeholder: placeholder,
        allowClear: true
      });
    });
  }

  $(document).ready(initTrexSelect2);

  // In case the form is injected dynamically or in blocks,
  // we dispatch a custom event after rendering from PHP.
  document.addEventListener('trex_forms_rendered', initTrexSelect2);
})(jQuery);