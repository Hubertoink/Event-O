<?php
/**
 * Integration tests against an installed, disposable WordPress site on *.invalid.
 * Run using CLI with EVENT_O_TEST_WP_ROOT pointing to that site's root directory.
 * No production database may be used. See README.md in this directory.
 */
if (PHP_SAPI !== 'cli' || !getenv('EVENT_O_TEST_WP_ROOT')) {
    exit(1);
}

$_SERVER['HTTP_HOST'] = 'event-o-audit.invalid';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'];
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'POST';
$quickEdit = in_array('--quick', $argv, true);
$adminSave = $quickEdit || in_array('--classic', $argv, true);
if ($adminSave) {
    define('WP_ADMIN', true);
    define('DOING_AJAX', $quickEdit);
} else {
    define('REST_REQUEST', true);
}
require rtrim(getenv('EVENT_O_TEST_WP_ROOT'), '/\\') . '/wp-load.php';
if (substr((string) wp_parse_url(home_url(), PHP_URL_HOST), -8) !== '.invalid') {
    fwrite(STDERR, "Tests require a disposable WordPress site with a .invalid hostname.\n");
    exit(1);
}

add_filter('pre_wp_mail', '__return_true');
// Let the test shutdown handler inspect endpoint output before buffers flush.
remove_action('shutdown', 'wp_ob_end_flush_all', 1);
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once dirname(__DIR__) . '/event-o.php';
if (!post_type_exists('event_o_event')) {
    event_o_init();
}
event_o_assign_capabilities();
$GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/event_o_event';

$checks = [];
$fixturePosts = [];
$fixtureTerms = [];
$fixtureUsers = [];
$feedCapture = false;
$feedExpected = [];
$suffix = bin2hex(random_bytes(5));
$admins = get_users(['role' => 'administrator', 'number' => 1]);
if (!$admins) {
    throw new RuntimeException('Test site needs an administrator.');
}
$adminId = (int) $admins[0]->ID;

function eo_check(string $name, bool $passed): void
{
    $GLOBALS['checks'][$name] = $passed;
}

function eo_term(string $taxonomy, string $label): array
{
    $slug = $label . '-' . $GLOBALS['suffix'];
    $term = wp_insert_term($slug, $taxonomy, ['slug' => $slug]);
    if (is_wp_error($term)) {
        throw new RuntimeException($term->get_error_message());
    }
    $GLOBALS['fixtureTerms'][] = [$term['term_id'], $taxonomy];
    return ['id' => (int) $term['term_id'], 'slug' => $slug];
}

function eo_event(string $label, string $status, int $author, int $category, string $password = ''): int
{
    $id = wp_insert_post([
        'post_type' => 'event_o_event', 'post_status' => $status,
        'post_title' => $label . '-' . $GLOBALS['suffix'], 'post_author' => $author,
        'post_content' => 'ORIGINAL-' . $label . '-' . $GLOBALS['suffix'],
        'post_password' => $password,
    ], true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $GLOBALS['fixturePosts'][] = $id;
    update_post_meta($id, EVENT_O_META_START_TS, time() + DAY_IN_SECONDS);
    wp_set_object_terms($id, [$category], 'event_o_category');
    return $id;
}

function eo_request(int $id, array $body): WP_REST_Response
{
    $request = new WP_REST_Request('POST', '/wp/v2/event_o_event' . ($id ? '/' . $id : ''));
    $request->set_body_params($body);
    return rest_do_request($request);
}

function eo_single(int $id): string
{
    $oldQuery = $GLOBALS['wp_query'] ?? null;
    $oldMainQuery = $GLOBALS['wp_the_query'] ?? null;
    $oldPost = $GLOBALS['post'] ?? null;
    $GLOBALS['wp_query'] = new WP_Query(['post_type' => 'event_o_event', 'p' => $id]);
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
    ob_start();
    try {
        require dirname(__DIR__) . '/templates/single-event.php';
        return ob_get_contents();
    } finally {
        ob_end_clean();
        $GLOBALS['wp_query'] = $oldQuery;
        $GLOBALS['wp_the_query'] = $oldMainQuery;
        $GLOBALS['post'] = $oldPost;
    }
}

// The calendar handlers exit, so finish assertions and clean fixtures at shutdown.
register_shutdown_function(static function (): void {
    if ($GLOBALS['feedCapture']) {
        $ical = ob_get_clean();
        foreach ($GLOBALS['feedExpected'] as $marker => $expected) {
            eo_check('calendar endpoint: ' . $marker, (strpos($ical, $marker) !== false) === $expected);
        }
    }
    $lastError = error_get_last();
    if ($lastError && in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        eo_check('no fatal errors', false);
    }
    wp_set_current_user($GLOBALS['adminId']);
    foreach (array_reverse($GLOBALS['fixturePosts']) as $id) {
        wp_delete_post($id, true);
    }
    foreach ($GLOBALS['fixtureTerms'] as [$id, $taxonomy]) {
        wp_delete_term($id, $taxonomy);
    }
    foreach ($GLOBALS['fixtureUsers'] as $id) {
        wp_delete_user($id);
    }
    $failed = array_keys(array_filter($GLOBALS['checks'], static function ($ok) { return !$ok; }));
    echo json_encode([
        'php' => PHP_VERSION, 'wordpress' => get_bloginfo('version'), 'theme' => get_stylesheet(),
        'plugin' => EVENT_O_VERSION, 'block_theme' => wp_is_block_theme(),
        'checks' => count($GLOBALS['checks']), 'failed' => $failed,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    if ($failed) {
        exit(1);
    }
});

try {
    wp_set_current_user($adminId);
    $userId = wp_insert_user([
        'user_login' => 'eo-test-' . $suffix, 'user_pass' => bin2hex(random_bytes(24)),
        'role' => 'event_o_contributor',
    ]);
    if (is_wp_error($userId)) {
        throw new RuntimeException($userId->get_error_message());
    }
    $fixtureUsers[] = $userId;
    $scope = [];
    foreach ([
        'event_o_category' => EVENT_O_USER_META_ALLOWED_CATS,
        'event_o_venue' => EVENT_O_USER_META_ALLOWED_VENUES,
        'event_o_organizer' => EVENT_O_USER_META_ALLOWED_ORGANIZERS,
    ] as $taxonomy => $metaKey) {
        $scope[$taxonomy] = ['allowed' => eo_term($taxonomy, 'allowed'), 'denied' => eo_term($taxonomy, 'denied')];
        update_user_meta($userId, $metaKey, [$scope[$taxonomy]['allowed']['slug']]);
    }
    $cat = $scope['event_o_category']['allowed']['id'];
    $own = eo_event('own-draft', 'draft', $userId, $cat);
    if ($adminSave) {
        require_once ABSPATH . 'wp-admin/includes/admin.php';
        wp_set_current_user($userId);
        $GLOBALS['pagenow'] = $quickEdit ? 'admin-ajax.php' : 'post.php';
        $_POST = [
            'action' => $quickEdit ? 'inline-save' : 'editpost',
            'post_ID' => $own, 'post_type' => 'event_o_event', 'post_status' => 'draft',
            'post_title' => 'Edited draft', 'tax_input' => [],
        ];
        $_POST[$quickEdit ? '_inline_edit' : '_wpnonce'] = wp_create_nonce($quickEdit ? 'inlineeditnonce' : 'update-post_' . $own);
        foreach ($scope as $taxonomy => $terms) {
            $_POST['tax_input'][$taxonomy] = [$terms['denied']['id']];
        }
        eo_check('no general post rights during save', !current_user_can('edit_posts'));
        eo_check('admin event save succeeds', edit_post() === $own && get_post_status($own) === 'draft');
        foreach ($scope as $taxonomy => $terms) {
            eo_check('forbidden assignment excluded: ' . $taxonomy, !has_term($terms['denied']['id'], $taxonomy, $own));
            eo_check('permitted assignment preserved: ' . $taxonomy, has_term($terms['allowed']['id'], $taxonomy, $own));
        }
        $_POST = [];
        exit;
    }
    $foreign = [];
    foreach (['draft', 'pending', 'publish', 'private', 'future', 'trash'] as $status) {
        $foreign[$status] = eo_event('foreign-' . $status, $status, $adminId, $cat);
        // Future posts require a future publication date, independently of event metadata.
        if ($status === 'future') {
            wp_update_post([
                'ID' => $foreign[$status], 'post_status' => 'future',
                'post_date' => wp_date('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'post_date_gmt' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            ]);
        }
        eo_check('fixture has expected status: ' . $status, get_post_status($foreign[$status]) === $status);
        foreach ($scope as $taxonomy => $terms) {
            wp_set_object_terms($foreign[$status], [$terms['allowed']['id']], $taxonomy);
        }
    }
    $protected = eo_event('protected', 'publish', $adminId, $cat, 'fixture-password');
    update_post_meta($protected, EVENT_O_META_PRICE, 'HIDDEN-PRICE-' . $suffix);
    $attachment = wp_insert_attachment(['post_title' => 'fixture', 'post_excerpt' => 'Audit Photographer', 'post_mime_type' => 'image/png', 'post_status' => 'inherit']);
    $fixturePosts[] = $attachment;
    update_post_meta($attachment, '_wp_attached_file', 'eo-test-' . $suffix . '.png');
    wp_update_attachment_metadata($attachment, ['file' => 'eo-test-' . $suffix . '.png', 'width' => 400, 'height' => 300, 'sizes' => []]);
    set_post_thumbnail($protected, $attachment);
    set_post_thumbnail($foreign['publish'], $attachment);

    $images = event_o_get_event_images($foreign['publish']);
    eo_check('image credits preserved', ($images[0]['credit'] ?? '') === 'Audit Photographer');
    $queryArgs = event_o_get_event_query_args(['perPage' => 100000]);
    eo_check('public query bound preserved', $queryArgs['posts_per_page'] <= event_o_get_public_event_limit());
    eo_check('CSS validation preserved', event_o_sanitize_css_color('#123456') === '#123456' && event_o_sanitize_css_color('red;position:fixed') === '');

    wp_set_current_user($userId);
    eo_check('contributor has no publication rights', !current_user_can('publish_event_o_events'));
    eo_check('event editing does not grant normal post rights', !current_user_can('edit_posts'));
    eo_check('event editing does not grant term management', !current_user_can('manage_categories'));
    eo_check('contributor can edit own event meta', current_user_can('edit_post_meta', $own, EVENT_O_META_PRICE));
    eo_check('contributor cannot edit published foreign meta', !current_user_can('edit_post_meta', $foreign['publish'], EVENT_O_META_PRICE));
    $testUser = wp_get_current_user();
    $testUser->add_cap('event_o_edit_scoped_events', false);
    eo_check('explicit scoped-edit capability remains required', !current_user_can('edit_post', $foreign['draft']));
    $testUser->remove_cap('event_o_edit_scoped_events');
    foreach ($foreign as $status => $id) {
        $allowed = in_array($status, ['draft', 'pending'], true);
        eo_check('scoped edit permission: ' . $status, current_user_can('edit_post', $id) === $allowed);
        $before = get_post_field('post_content', $id);
        $response = eo_request($id, ['content' => 'EDITED-' . $suffix]);
        eo_check('REST scoped edit: ' . $status, $response->get_status() === ($allowed ? 200 : 403));
        if (!$allowed) {
            eo_check('blocked content unchanged: ' . $status, get_post_field('post_content', $id) === $before);
        }
    }
    foreach ($scope as $taxonomy => $terms) {
        $tax = get_taxonomy($taxonomy);
        $restBase = $tax->rest_base ?: $tax->name;
        $before = get_post_field('post_content', $own);
        $response = eo_request($own, [$restBase => [$terms['denied']['id']], 'content' => 'MUST-NOT-SAVE']);
        eo_check('REST forbidden terms rejected: ' . $taxonomy, $response->get_status() === 403);
        eo_check('invalid terms cause no partial content write: ' . $taxonomy, get_post_field('post_content', $own) === $before);
        $response = eo_request($own, [$restBase => [$terms['allowed']['id']]]);
        eo_check('REST allowed terms accepted: ' . $taxonomy, $response->get_status() === 200);
        wp_set_object_terms($own, [$terms['denied']['id']], $taxonomy);
        eo_check('non-REST assignment constrained: ' . $taxonomy, !in_array($terms['denied']['slug'], wp_get_object_terms($own, $taxonomy, ['fields' => 'slugs']), true));
    }
    $beforeCount = (int) wp_count_posts('event_o_event')->draft;
    $response = eo_request(0, ['title' => 'FORBIDDEN-CREATE-' . $suffix, 'event_o_category' => [$scope['event_o_category']['denied']['id']]]);
    eo_check('forbidden REST creation rejected before insert', $response->get_status() === 403 && (int) wp_count_posts('event_o_event')->draft === $beforeCount);
    $response = eo_request(0, ['title' => 'ALLOWED-CREATE-' . $suffix, 'event_o_category' => [$cat]]);
    eo_check('allowed REST creation works', $response->get_status() === 201);
    if ($response->get_status() === 201) {
        $fixturePosts[] = $response->get_data()['id'];
    }
    ob_start();
    event_o_render_event_details_metabox(get_post($own));
    $metabox = ob_get_clean();
    eo_check('private title hidden in metabox', strpos($metabox, 'foreign-private-' . $suffix) === false);
    eo_check('readable public title remains in metabox', strpos($metabox, 'foreign-publish-' . $suffix) !== false);
    wp_set_current_user($adminId);
    eo_check('administrator retains editing rights', current_user_can('edit_post', $foreign['publish']) && current_user_can('edit_post', $foreign['private']));

    wp_set_current_user(0);
    $response = rest_do_request(new WP_REST_Request('GET', '/wp/v2/event_o_event/' . $protected));
    eo_check('public REST response hides protected content and price', $response->get_status() === 200
        && strpos(wp_json_encode($response->get_data()), 'ORIGINAL-protected-' . $suffix) === false
        && strpos(wp_json_encode($response->get_data()), 'HIDDEN-PRICE-' . $suffix) === false);
    $related = event_o_get_related_events($foreign['publish'], 100, $cat);
    eo_check('protected event absent from related events', !in_array($protected, array_column($related, 'id'), true));
    update_post_meta($foreign['publish'], EVENT_O_META_RELATED_EVENT_ID, $protected);
    eo_check('protected event reference hidden', event_o_get_referenced_event_data($foreign['publish']) === null);
    foreach (['list', 'program', 'carousel', 'grid', 'hero', 'calendar'] as $kind) {
        $render = 'event_o_render_event_' . $kind . '_block';
        $html = $render(['categories' => $scope['event_o_category']['allowed']['slug'], 'perPage' => 100]);
        eo_check('public block still renders: ' . $kind, strpos($html, 'foreign-publish-' . $suffix) !== false);
        eo_check('protected title hidden from block: ' . $kind, strpos($html, 'protected-' . $suffix) === false);
    }
    $headCount = did_action('wp_head');
    $footerCount = did_action('wp_footer');
    $html = eo_single($foreign['publish']);
    eo_check('single page runs theme hooks once', did_action('wp_head') === $headCount + 1 && did_action('wp_footer') === $footerCount + 1);
    eo_check('single page uses the active theme type', wp_is_block_theme()
        ? strpos($html, 'class="wp-site-blocks"') !== false
        : did_action('get_header') > 0 && did_action('get_footer') > 0);
    eo_check('public Open Graph image preserved', strpos($html, 'property="og:image"') !== false);
    eo_check('public image credit rendered', strpos($html, 'Picture by Audit Photographer') !== false);
    eo_check('public page does not expose protected excerpt', strpos($html, 'ORIGINAL-protected-' . $suffix) === false);
    $html = eo_single($protected);
    eo_check('protected event has no public Open Graph image', strpos($html, 'property="og:image"') === false);
    eo_check('protected page requests password', strpos($html, 'post-password-form') !== false);
    eo_check('protected page hides content and metadata', strpos($html, 'ORIGINAL-protected-' . $suffix) === false && strpos($html, 'HIDDEN-PRICE-' . $suffix) === false);
    require_once ABSPATH . WPINC . '/class-phpass.php';
    $hasher = new PasswordHash(8, true);
    $_COOKIE['wp-postpass_' . COOKIEHASH] = $hasher->HashPassword('fixture-password');
    $html = eo_single($protected);
    eo_check('correct password unlocks event page', strpos($html, 'ORIGINAL-protected-' . $suffix) !== false && strpos($html, 'HIDDEN-PRICE-' . $suffix) !== false);
    unset($_COOKIE['wp-postpass_' . COOKIEHASH]);

    $dieHandler = static function () {
        return static function ($message, $title, $args) {
            throw new RuntimeException('ical-denied', (int) ($args['response'] ?? 0));
        };
    };
    add_filter('wp_die_handler', $dieHandler);
    set_query_var('event_o_ical_download', $protected);
    try {
        event_o_handle_ical_download();
        eo_check('protected iCal rejects anonymous access', false);
    } catch (RuntimeException $error) {
        eo_check('protected iCal rejects anonymous access', $error->getMessage() === 'ical-denied' && in_array($error->getCode(), [403, 404], true));
    } finally {
        remove_filter('wp_die_handler', $dieHandler);
    }

    wp_set_current_user($adminId);
    $recursiveCat = eo_term('event_o_category', 'recursive');
    $recursiveId = eo_event('recursive-event', 'publish', $adminId, $recursiveCat['id']);
    $depth = 0;
    $guard = static function ($content) use (&$depth) {
        if (++$depth > 5) {
            throw new RuntimeException('Recursion test safety limit exceeded.');
        }
        return $content;
    };
    $leave = static function ($content) use (&$depth) { --$depth; return $content; };
    add_filter('the_content', $guard, 0);
    add_filter('the_content', $leave, PHP_INT_MAX);
    foreach (['list', 'program'] as $outer) {
        foreach (['list', 'program'] as $inner) {
            wp_set_current_user($adminId);
            wp_update_post(['ID' => $recursiveId, 'post_content' => 'BODY-SAFE <!-- wp:event-o/event-' . $inner . ' {"categories":"' . $recursiveCat['slug'] . '"} /-->']);
            wp_set_current_user(0);
            $render = 'event_o_render_event_' . $outer . '_block';
            $html = $render(['categories' => $recursiveCat['slug']]);
            eo_check('recursive combination completes: ' . $outer . '/' . $inner, substr_count(wp_strip_all_tags($html), 'recursive-event-' . $suffix) === 1 && strpos($html, 'BODY-SAFE') !== false && $depth === 0);
            eo_check('sibling collection renders: ' . $outer . '/' . $inner, $render(['categories' => $recursiveCat['slug']]) !== '');
        }
    }
    remove_filter('the_content', $guard, 0);
    remove_filter('the_content', $leave, PHP_INT_MAX);
    $throwOnce = static function () { throw new RuntimeException('fixture-render-failure'); };
    add_filter('the_content', $throwOnce);
    try {
        event_o_render_event_list_block(['categories' => $recursiveCat['slug']]);
    } catch (RuntimeException $error) {
        eo_check('render exception propagated', $error->getMessage() === 'fixture-render-failure');
    } finally {
        remove_filter('the_content', $throwOnce);
    }
    eo_check('render guard resets after exception', event_o_render_event_program_block(['categories' => $recursiveCat['slug']]) !== '');

    // Both feed and authorized single-download branches intentionally exit.
    $feedCapture = true;
    ob_start();
    if (in_array('--download', $argv, true)) {
        $_COOKIE['wp-postpass_' . COOKIEHASH] = $hasher->HashPassword('fixture-password');
        $feedExpected = ['BEGIN:VCALENDAR' => true, 'SUMMARY:Protected: protected-' . $suffix => true, 'DTSTART:' => true];
        set_query_var('event_o_ical_download', $protected);
        event_o_handle_ical_download();
    } else {
        $feedExpected = ['BEGIN:VCALENDAR' => true, 'SUMMARY:foreign-publish-' . $suffix => true, 'SUMMARY:Protected: protected-' . $suffix => false];
        set_query_var('event_o_ical_feed', 1);
        event_o_handle_ical_feed();
    }
    eo_check('calendar endpoint exited normally', false);
} catch (Throwable $error) {
    eo_check('unexpected exception: ' . $error->getMessage(), false);
}
