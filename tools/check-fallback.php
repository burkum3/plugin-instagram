<?php
/**
 * Comprueba que el feed conserva las últimas publicaciones si Instagram falla.
 * Cambia las opciones del plugin: usar solo en un WordPress de pruebas.
 *
 * Uso:  php tools/check-fallback.php ruta/al/wordpress
 */
require $argv[1] . '/wp-load.php';

$mode = 'ok';
$calls = 0;
add_filter('pre_wp_mail', '__return_true');
add_filter('pre_http_request', function ($r, $args, $url) use (&$mode, &$calls) {
    if (false === strpos($url, 'graph.instagram.com')) {
        return $r;
    }
    $calls++;
    if ('red' === $mode) {
        return new WP_Error('http_request_failed', 'timeout');
    }
    $media = false !== strpos($url, 'me/media');
    if ('revocado' === $mode || ('posts' === $mode && $media)) {
        $body = '{"error":{"code":190,"message":"Token revocado"}}';
    } elseif ('html' === $mode) {
        $body = '<html>502</html>';
    } elseif ($media) {
        $body = wp_json_encode(array('data' => 'vacio' === $mode ? array() : array_map(function ($i) use ($mode) {
            return array('id' => $i, 'media_type' => 'IMAGE', 'media_url' => "https://e.test/$mode-$i.jpg", 'permalink' => "https://e.test/p/$i");
        }, range(1, 12))));
    } else {
        $body = wp_json_encode(array('id' => 1, 'username' => 'cuenta_' . $mode));
    }
    return array('headers' => array(), 'body' => $body, 'response' => array('code' => 200, 'message' => ''), 'cookies' => array());
}, 10, 3);

$fails = 0;
$check = function ($name, $ok) use (&$fails) {
    echo $ok ? 'ok    ' : 'FALLO ', $name, "\n";
    $fails += $ok ? 0 : 1;
};
$feed = function ($limit = 3) {
    return (new Instagram_Feed_API('prueba'))->get_feed($limit);
};
$expire = function () {
    Instagram_Feed_API::clear_cache();
};

delete_option('instagram_feed_backup');
$expire();
$mode = 'revocado';
$check('sin copia, devuelve el error', is_wp_error($feed()));

foreach (array('revocado', 'posts', 'red', 'html') as $failure) {
    $mode = 'ok';
    $expire();
    $feed();
    $mode = $failure;
    $expire();
    $f = $feed();
    $check("$failure: mantiene perfil y posts", !is_wp_error($f) && 'cuenta_ok' === $f['profile']['username'] && 'https://e.test/ok-1.jpg' === $f['posts'][0]['media_url']);
    $before = $calls;
    $check("$failure: no vuelve a llamar enseguida y respeta el límite", 5 === count($feed(5)['posts']) && $before === $calls);
}

$check('el aviso del token queda guardado', 'Token revocado' === get_option('instagram_feed_token_error'));
$mode = 'nueva';
$expire();
$check('al reconectar se actualiza', 'cuenta_nueva' === $feed()['profile']['username']);
$mode = 'vacio';
$expire();
$check('cuenta sin posts no muestra los antiguos', array() === $feed()['posts']);

exit($fails ? 1 : 0);
