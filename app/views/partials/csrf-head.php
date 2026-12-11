<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php /* Para el <head> de toda página con peticiones fetch POST: token CSRF + script que lo envía. */ ?>
  <?= Csrf::meta() ?>

  <script src="public/js/csrf.js?v=20261210"></script>
