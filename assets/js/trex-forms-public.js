(function($){
  function initTrexSelect2(){
    if (!$.fn.select2) return;
    $('.trex-select2').each(function(){
      var $el = $(this);
      if ($el.data('select2')) return;
      var placeholder = $el.attr('data-placeholder') || '';
      $el.select2({
        width: '100%',
        placeholder: placeholder,
        allowClear: true,
        theme: 'bootstrap-5'
      });
    });
  }

  function initCloseableMessages(scope){
    var $scope = scope ? $(scope) : $(document);
    $scope.find('.trex-success-message, .trex-error-message').each(function(){
      var $msg = $(this);
      if (!$msg.find('.trex-close-btn').length) {
        $msg.append('<a href="#" class="trex-close-btn" aria-label="Close">&times;</a>');
      }
    });

    $(document).off('click.trexClose').on('click.trexClose', '.trex-close-btn', function(e){
      e.preventDefault();
      $(this).closest('.trex-success-message, .trex-error-message').fadeOut(300);
    });
  }

  // reCAPTCHA v3: intercept submit, get token, then submit
  function initRecaptchaV3(){
    var $forms = $('form[data-trex-recaptcha-v3="1"][data-sitekey]');
    if (!$forms.length) return;

    $forms.each(function(){
      var $form = $(this);
      if ($form.data('trex-v3-bound')) return;
      $form.data('trex-v3-bound', true);

      $form.on('submit', function(e){
        var siteKey = $form.attr('data-sitekey');
        var $tokenField = $form.find('input[name="trex_recaptcha_v3_token"]');
        if (!window.grecaptcha || !siteKey) return; // let it submit (server will reject if needed)

        if ($tokenField.val()) return; // token already present (avoid loop)

        e.preventDefault();
        grecaptcha.ready(function(){
          grecaptcha.execute(siteKey, {action: 'trex_forms_submit'}).then(function(token){
            $tokenField.val(token);
            $form.trigger('submit');
          }).catch(function(){
            // If grecaptcha fails, submit anyway and let server handle error message
            $form.trigger('submit');
          });
        });
      });
    });
  }

  $(document).ready(function(){
    initTrexSelect2();
    initCloseableMessages();
    initRecaptchaV3();

    document.addEventListener('trex_forms_rendered', function(){
      initTrexSelect2();
      initCloseableMessages('.trex-form');
      initRecaptchaV3();
    });
  });
})(jQuery);