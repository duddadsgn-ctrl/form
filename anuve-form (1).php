<?php
/**
 * Plugin Name: Anuve Form — Formulário Progressivo
 * Description: Formulário de qualificação de leads estilo Typeform, embutido em seção via shortcode [anuve_form]. Salva no banco, envia e-mail e dispara webhook Zapier.
 * Version:     1.0.0
 * Author:      Anuve Digital
 * Text Domain: anuve-form
 */

defined( 'ABSPATH' ) || exit;

// ═══════════════════════════════════════════════════════
// DEFAULTS
// ═══════════════════════════════════════════════════════
function anuveform_defaults() {
    return [
        'notify_email' => 'ivanenriqueales@gmail.com',
        'redirect_url' => 'https://anuvedigital.com.br/obrigado',
        'webhook_url'  => 'https://hooks.zapier.com/hooks/catch/25178606/4ofsqjq/',
    ];
}

function anuveform_get() {
    return wp_parse_args( get_option( 'anuve_form_settings', [] ), anuveform_defaults() );
}

// ═══════════════════════════════════════════════════════
// ATIVAÇÃO — cria tabela
// ═══════════════════════════════════════════════════════
register_activation_hook( __FILE__, 'anuveform_activate' );
function anuveform_activate() {
    global $wpdb;
    $t   = $wpdb->prefix . 'anuve_leads';
    $sql = "CREATE TABLE IF NOT EXISTS {$t} (
        id           mediumint(9)  NOT NULL AUTO_INCREMENT,
        data_envio   datetime      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        nome         varchar(255)  NOT NULL DEFAULT '',
        email        varchar(255)  NOT NULL DEFAULT '',
        empresa      varchar(255)  NOT NULL DEFAULT '',
        site_insta   varchar(255)  NOT NULL DEFAULT '',
        faturamento  varchar(100)  NOT NULL DEFAULT '',
        PRIMARY KEY  (id)
    ) {$wpdb->get_charset_collate()};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

// ═══════════════════════════════════════════════════════
// ADMIN — menus
// ═══════════════════════════════════════════════════════
add_action( 'admin_menu', 'anuveform_admin_menu' );
function anuveform_admin_menu() {
    add_menu_page(
        'Anuve Leads', 'Anuve Leads', 'manage_options',
        'anuve-form', 'anuveform_page_submissions',
        'dashicons-groups', 25
    );
    add_submenu_page( 'anuve-form', 'Leads',          'Leads',          'manage_options', 'anuve-form',          'anuveform_page_submissions' );
    add_submenu_page( 'anuve-form', 'Configurações',  'Configurações',  'manage_options', 'anuve-form-settings', 'anuveform_page_settings'    );
}

// ═══════════════════════════════════════════════════════
// PÁGINA: LEADS / INSCRIÇÕES
// ═══════════════════════════════════════════════════════
function anuveform_page_submissions() {
    global $wpdb;
    $t = $wpdb->prefix . 'anuve_leads';

    if ( isset( $_GET['export'] ) && current_user_can( 'manage_options' ) ) {
        anuveform_export_csv(); return;
    }

    if ( isset( $_GET['delete'] ) && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'anuve_del_' . intval( $_GET['delete'] ) );
        $wpdb->delete( $t, [ 'id' => intval( $_GET['delete'] ) ] );
        echo '<div class="notice notice-success"><p>Lead removido com sucesso.</p></div>';
    }

    $rows  = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY data_envio DESC" );
    $total = count( $rows );
    ?>
    <style>
        .av-card{background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px 24px;margin-bottom:14px}
        .av-ch{display:flex;align-items:baseline;justify-content:space-between;border-bottom:2px solid #4BC1A5;padding-bottom:8px;margin-bottom:14px}
        .av-cn{font-size:16px;font-weight:700;color:#111}
        .av-cd{font-size:12px;color:#999}
        .av-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px}
        .av-ii label{display:block;font-size:10px;color:#aaa;text-transform:uppercase;letter-spacing:.5px;margin-bottom:2px}
        .av-ii span{font-size:13px;color:#222}
        .av-fat{display:inline-block;background:#E8F8F5;color:#2a9d85;border:1px solid #4BC1A5;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600}
        .av-del{font-size:11px;color:#c00;text-decoration:none}.av-del:hover{color:#800}
        .av-badge{background:#4BC1A5;color:#fff;padding:2px 12px;border-radius:20px;font-size:12px;font-weight:700;margin-left:10px}
    </style>
    <div class="wrap">
        <h1>Leads Anuve <span class="av-badge"><?= esc_html( $total ) ?> leads</span></h1>
        <p><a class="button button-primary" href="<?= esc_url( add_query_arg( 'export', '1' ) ) ?>">⬇ Exportar CSV</a></p>

        <?php if ( ! $rows ) : ?>
            <p style="color:#666;margin-top:16px;">Nenhum lead ainda. Assim que alguém preencher o formulário, aparecerá aqui.</p>
        <?php endif; ?>

        <?php foreach ( $rows as $row ) : ?>
        <div class="av-card">
            <div class="av-ch">
                <div>
                    <span class="av-cn"><?= esc_html( $row->nome ) ?></span>
                    <span class="av-cd"> · <?= esc_html( $row->data_envio ) ?></span>
                </div>
                <a class="av-del"
                   href="<?= esc_url( wp_nonce_url( add_query_arg( 'delete', $row->id ), 'anuve_del_' . $row->id ) ) ?>"
                   onclick="return confirm('Remover este lead?')">✕ Remover</a>
            </div>
            <div class="av-grid">
                <div class="av-ii"><label>E-mail</label><span><?= esc_html( $row->email ) ?></span></div>
                <div class="av-ii"><label>Empresa</label><span><?= esc_html( $row->empresa ) ?></span></div>
                <div class="av-ii"><label>Site / Instagram</label><span><?= esc_html( $row->site_insta ) ?></span></div>
                <div class="av-ii"><label>Faturamento Mensal</label><span class="av-fat"><?= esc_html( $row->faturamento ) ?></span></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
}

// ═══════════════════════════════════════════════════════
// PÁGINA: CONFIGURAÇÕES
// ═══════════════════════════════════════════════════════
function anuveform_page_settings() {
    $s     = anuveform_get();
    $saved = isset( $_GET['saved'] );
    ?>
    <?php if ( $saved ) : ?>
        <div class="notice notice-success is-dismissible"><p>✓ Configurações salvas com sucesso.</p></div>
    <?php endif; ?>

    <div class="wrap" style="max-width:700px">
        <h1>Configurações — Anuve Form</h1>

        <div style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:24px 28px;margin-top:16px">
            <form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
                <input type="hidden" name="action" value="anuveform_save">
                <?php wp_nonce_field( 'anuveform_save' ); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="notify_email">E-mail de notificação</label></th>
                        <td>
                            <input type="email" id="notify_email" name="notify_email"
                                   value="<?= esc_attr( $s['notify_email'] ) ?>" class="regular-text">
                            <p class="description">Endereço que receberá os dados de cada novo lead.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="redirect_url">URL de Redirecionamento</label></th>
                        <td>
                            <input type="url" id="redirect_url" name="redirect_url"
                                   value="<?= esc_attr( $s['redirect_url'] ) ?>" class="regular-text">
                            <p class="description">Página para onde o lead será enviado após o envio do formulário.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="webhook_url">Webhook URL (Zapier)</label></th>
                        <td>
                            <input type="url" id="webhook_url" name="webhook_url"
                                   value="<?= esc_attr( $s['webhook_url'] ) ?>" class="regular-text">
                            <p class="description">Endpoint Zapier que receberá os dados via POST (JSON).</p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary button-large">💾 Salvar Configurações</button>
                </p>
            </form>
        </div>

        <div style="background:#F0FAF8;border:1px solid #4BC1A5;border-radius:8px;padding:18px 24px;margin-top:20px">
            <strong style="display:block;margin-bottom:8px">📋 Como usar o formulário</strong>
            <p style="margin:0 0 10px;font-size:13px;color:#444">Cole este shortcode em qualquer página, seção ou bloco de texto:</p>
            <code style="display:block;font-size:15px;padding:10px 14px;background:#fff;border-radius:4px;border:1px solid #c8eee5">[anuve_form]</code>
            <p style="margin:10px 0 0;font-size:12px;color:#777">Compatível com Elementor (bloco Shortcode), Gutenberg e qualquer tema WordPress.</p>
        </div>
    </div>
    <?php
}

// ═══════════════════════════════════════════════════════
// SALVAR CONFIGURAÇÕES
// ═══════════════════════════════════════════════════════
add_action( 'admin_post_anuveform_save', 'anuveform_save_settings' );
function anuveform_save_settings() {
    check_admin_referer( 'anuveform_save' );
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Sem permissão.' );

    update_option( 'anuve_form_settings', [
        'notify_email' => sanitize_email(   wp_unslash( $_POST['notify_email'] ?? '' ) ),
        'redirect_url' => esc_url_raw(      wp_unslash( $_POST['redirect_url'] ?? '' ) ),
        'webhook_url'  => esc_url_raw(      wp_unslash( $_POST['webhook_url']  ?? '' ) ),
    ] );

    wp_redirect( admin_url( 'admin.php?page=anuve-form-settings&saved=1' ) );
    exit;
}

// ═══════════════════════════════════════════════════════
// EXPORT CSV
// ═══════════════════════════════════════════════════════
function anuveform_export_csv() {
    global $wpdb;
    if ( ! current_user_can( 'manage_options' ) ) wp_die();

    $rows = $wpdb->get_results(
        'SELECT * FROM ' . $wpdb->prefix . 'anuve_leads ORDER BY data_envio DESC',
        ARRAY_A
    );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="leads-anuve-' . date( 'Y-m-d' ) . '.csv"' );

    $f = fopen( 'php://output', 'w' );
    fprintf( $f, chr(0xEF) . chr(0xBB) . chr(0xBF) ); // BOM UTF-8

    fputcsv( $f, [ 'ID', 'Data', 'Nome', 'E-mail', 'Empresa', 'Site/Instagram', 'Faturamento' ], ';' );
    foreach ( $rows as $r ) {
        fputcsv( $f, [
            $r['id'], $r['data_envio'], $r['nome'],
            $r['email'], $r['empresa'], $r['site_insta'], $r['faturamento'],
        ], ';' );
    }
    fclose( $f );
    exit;
}

// ═══════════════════════════════════════════════════════
// REST API — recebe, salva, envia e-mail e webhook
// ═══════════════════════════════════════════════════════
add_action( 'rest_api_init', function () {
    register_rest_route( 'anuve-form/v1', '/submit', [
        'methods'             => 'POST',
        'callback'            => 'anuveform_api_submit',
        'permission_callback' => '__return_true',
    ] );
} );

function anuveform_api_submit( WP_REST_Request $req ) {
    global $wpdb;
    $s = anuveform_get();
    $d = $req->get_json_params();

    if ( empty( $d['nome'] ) && empty( $d['email'] ) ) {
        return new WP_Error( 'invalid', 'Dados insuficientes.', [ 'status' => 400 ] );
    }

    $data = [
        'nome'        => sanitize_text_field( $d['nome']       ?? '' ),
        'email'       => sanitize_email(      $d['email']      ?? '' ),
        'empresa'     => sanitize_text_field( $d['empresa']    ?? '' ),
        'site_insta'  => sanitize_text_field( $d['site_insta'] ?? '' ),
        'faturamento' => sanitize_text_field( $d['faturamento']?? '' ),
    ];

    $ok = $wpdb->insert( $wpdb->prefix . 'anuve_leads', $data );
    if ( ! $ok ) {
        return new WP_Error( 'db', 'Erro ao salvar no banco de dados.', [ 'status' => 500 ] );
    }
    $insert_id = $wpdb->insert_id;

    // ── E-mail de notificação ────────────────────────────
    if ( ! empty( $s['notify_email'] ) ) {
        $primeiro_nome = explode( ' ', $data['nome'] )[0];
        $subject = '🎯 Novo Lead Anuve — ' . $data['nome'];

        $body  = "Olá, Ivan!\n\n";
        $body .= "Um novo lead acabou de preencher o formulário da Anuve.\n\n";
        $body .= "───────────────────────────────\n";
        $body .= "👤 Nome:              " . $data['nome']        . "\n";
        $body .= "📧 E-mail:            " . $data['email']       . "\n";
        $body .= "🏢 Empresa:           " . $data['empresa']     . "\n";
        $body .= "🌐 Site / Instagram:  " . $data['site_insta']  . "\n";
        $body .= "💰 Faturamento/mês:   " . $data['faturamento'] . "\n";
        $body .= "───────────────────────────────\n\n";
        $body .= "📅 Data: " . current_time( 'mysql' ) . "\n";
        $body .= "🆔 ID interno: #" . $insert_id . "\n\n";
        $body .= "Acesse o painel para ver todos os leads:\n";
        $body .= admin_url( 'admin.php?page=anuve-form' ) . "\n\n";
        $body .= "— Anuve Digital\n";

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: Anuve Form <no-reply@anuvedigital.com.br>',
        ];

        wp_mail( $s['notify_email'], $subject, $body, $headers );
    }

    // ── Webhook Zapier ───────────────────────────────────
    if ( ! empty( $s['webhook_url'] ) ) {
        $payload = array_merge( $data, [
            'id'         => $insert_id,
            'data_envio' => current_time( 'mysql' ),
            'source_url' => get_site_url(),
        ] );

        wp_remote_post( $s['webhook_url'], [
            'headers'  => [ 'Content-Type' => 'application/json' ],
            'body'     => wp_json_encode( $payload ),
            'timeout'  => 10,
            'blocking' => false,
        ] );
    }

    return [
        'success'      => true,
        'id'           => $insert_id,
        'redirect_url' => $s['redirect_url'],
    ];
}

// ═══════════════════════════════════════════════════════
// SHORTCODE [anuve_form]
// ═══════════════════════════════════════════════════════
add_shortcode( 'anuve_form', 'anuveform_shortcode' );
function anuveform_shortcode( $atts = [] ) {
    static $loaded = false;
    if ( $loaded ) return '<!-- Anuve Form: apenas um formulário por página. -->';
    $loaded = true;

    ob_start();
    anuveform_render( anuveform_get() );
    return ob_get_clean();
}

// Fonte via wp_enqueue
add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'anuve-form-inter',
        'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap',
        [],
        null
    );
} );

// ═══════════════════════════════════════════════════════
// RENDER DO FORMULÁRIO
// ═══════════════════════════════════════════════════════
function anuveform_render( $s ) {
    $api_url     = esc_js( rest_url( 'anuve-form/v1/submit' ) );
    $redirect    = esc_js( $s['redirect_url'] );

    $faturamento_opts = [
        'A' => 'Menos de R$ 100 mil / mês',
        'B' => 'R$ 100 mil a R$ 250 mil / mês',
        'C' => 'R$ 250 mil a R$ 500 mil / mês',
        'D' => 'R$ 500 mil a R$ 1 milhão / mês',
        'E' => 'Acima de R$ 1 milhão / mês',
    ];

    // Total de steps sem a tela de sucesso (para a barra de progresso)
    $total_steps = 5; // nome, email, empresa, site, faturamento
    ?>
<!-- ══ Anuve Form v1 ════════════════════════════════════ -->
<style id="af-style">
.af-wrap,
.af-wrap * { box-sizing: border-box; margin: 0; padding: 0; }

.af-wrap {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: #FFFFFF;
    width: 100%;
    max-width: 700px;
    margin: 0 auto;
    position: relative;
    height: 520px;
    overflow: hidden;
    border: 1px solid #EBEBEB;
    border-radius: 12px;
    box-shadow: 0 4px 32px rgba(0,0,0,.07);
}

/* Barra de progresso */
.af-pbar-track {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: #F0F0F0;
    z-index: 20;
}
.af-pbar-fill {
    height: 100%;
    background: #4BC1A5;
    width: 0%;
    transition: width .55s ease;
}

/* Steps */
.af-step {
    position: absolute;
    inset: 0;
    padding: 58px 64px 44px;
    display: flex;
    align-items: center;
    opacity: 0;
    transform: translateY(28px);
    pointer-events: none;
    transition: opacity .45s ease, transform .45s ease;
}
.af-step.active  { opacity: 1; transform: translateY(0);   pointer-events: all; }
.af-step.af-exit { opacity: 0; transform: translateY(-28px); pointer-events: none; }

.af-step-inner { width: 100%; }

/* Número */
.af-num {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    color: #4BC1A5;
    margin-bottom: 14px;
}

/* Pergunta */
.af-q {
    font-size: clamp(20px, 2.6vw, 26px);
    font-weight: 400;
    color: #111111;
    line-height: 1.35;
    margin-bottom: 6px;
}
.af-q strong { font-weight: 700; }

/* Subtítulo */
.af-sub {
    font-size: 13px;
    color: #9A9A9A;
    margin-bottom: 22px;
    line-height: 1.6;
}

/* Input */
.af-input {
    display: block;
    width: 100%;
    background: transparent;
    border: none;
    border-bottom: 2px solid #E4E4E4;
    font-family: inherit;
    font-size: 20px;
    color: #111;
    padding: 10px 0;
    outline: none;
    caret-color: #4BC1A5;
    transition: border-color .3s;
}
.af-input:focus { border-bottom-color: #4BC1A5; }
.af-input::placeholder { color: #CCCCCC; font-size: 17px; }

/* Erro */
.af-err {
    font-size: 12px;
    color: #E53E3E;
    height: 18px;
    margin-top: 5px;
    opacity: 0;
    transition: opacity .2s;
}
.af-err.show { opacity: 1; }

/* Ações */
.af-actions {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-top: 28px;
}

.af-btn-next {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: #4BC1A5;
    color: #111111;
    border: none;
    border-radius: 6px;
    padding: 13px 30px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background .25s, transform .2s, box-shadow .25s;
}
.af-btn-next:hover {
    background: #38ae93;
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(75,193,165,.28);
}

.af-btn-back {
    background: transparent;
    border: none;
    color: #BBBBBB;
    font-family: inherit;
    font-size: 12px;
    letter-spacing: .5px;
    cursor: pointer;
    transition: color .25s;
    padding: 10px 0;
}
.af-btn-back:hover { color: #111; }

/* Hint teclado */
.af-hint {
    margin-top: 14px;
    font-size: 11px;
    color: #DADADA;
}
.af-hint kbd {
    background: #F6F6F6;
    border: 1px solid #E4E4E4;
    border-radius: 3px;
    padding: 1px 5px;
    font-size: 10px;
    color: #AAAAAA;
}

/* ── Choices (Faturamento) ─────────────────────────── */
.af-choices {
    display: flex;
    flex-direction: column;
    gap: 9px;
    margin-top: 6px;
}
.af-choice {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #FFFFFF;
    border: 1.5px solid #E8E8E8;
    border-radius: 8px;
    padding: 12px 16px;
    font-family: inherit;
    font-size: 14px;
    color: #333;
    text-align: left;
    cursor: pointer;
    transition: border-color .2s, background .2s, transform .15s;
    width: 100%;
}
.af-choice:hover {
    border-color: #4BC1A5;
    background: #F4FDFB;
    transform: translateX(4px);
}
.af-choice.selected {
    border-color: #4BC1A5;
    background: #EAF9F6;
    color: #111;
    font-weight: 500;
}
.af-choice-letter {
    min-width: 26px;
    height: 26px;
    border-radius: 5px;
    border: 1.5px solid #E0E0E0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
    color: #AAAAAA;
    transition: background .2s, color .2s, border-color .2s;
}
.af-choice.selected .af-choice-letter {
    background: #4BC1A5;
    color: #fff;
    border-color: #4BC1A5;
}
.af-choice:hover .af-choice-letter {
    border-color: #4BC1A5;
    color: #4BC1A5;
}

/* ── Sucesso ────────────────────────────────────────── */
.af-success-step {
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}
.af-success-icon {
    width: 62px;
    height: 62px;
    border-radius: 50%;
    background: #EAF9F6;
    border: 2px solid #4BC1A5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    color: #4BC1A5;
    margin-bottom: 20px;
}
.af-success-title {
    font-size: clamp(22px, 3vw, 30px);
    font-weight: 700;
    color: #111;
    margin-bottom: 12px;
    line-height: 1.3;
}
.af-success-title em { font-style: normal; color: #4BC1A5; }
.af-success-msg {
    font-size: 14px;
    color: #888;
    line-height: 1.75;
    max-width: 380px;
}
.af-dots {
    display: flex;
    gap: 8px;
    margin-top: 22px;
    justify-content: center;
}
.af-dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    background: #4BC1A5;
    animation: af-pulse 1.5s infinite;
}
.af-dot:nth-child(2) { animation-delay: .22s; }
.af-dot:nth-child(3) { animation-delay: .44s; }
@keyframes af-pulse {
    0%, 80%, 100% { opacity: .2; transform: scale(.7); }
    40%            { opacity: 1;  transform: scale(1);  }
}

/* ── Mobile ─────────────────────────────────────────── */
@media (max-width: 680px) {
    .af-wrap  { height: auto; min-height: 480px; border-radius: 0; border-left: none; border-right: none; }
    .af-step  { padding: 52px 28px 40px; position: relative; }
    .af-step:not(.active) { display: none; }
    .af-step.active { position: relative; opacity: 1; transform: none; }
    .af-step.af-exit { display: none; }
    .af-q    { font-size: 19px; }
    .af-input { font-size: 18px; }
    .af-hint  { display: none; }
    .af-choices { gap: 8px; }
    .af-choice  { font-size: 13px; padding: 11px 14px; }
}
</style>

<div class="af-wrap" id="af-form-wrap">

    <div class="af-pbar-track"><div class="af-pbar-fill" id="af-pbar"></div></div>

    <!-- STEP 0: Nome -->
    <div class="af-step active" id="af-s0">
        <div class="af-step-inner">
            <div class="af-num">01 &nbsp;→</div>
            <p class="af-q">Qual é o seu <strong>nome completo?</strong></p>
            <input class="af-input" type="text" id="af-nome"
                   placeholder="Digite seu nome..." autocomplete="name">
            <div class="af-err" id="af-err-nome">Por favor, informe seu nome completo.</div>
            <div class="af-actions">
                <button class="af-btn-next" onclick="afNext()">
                    Continuar
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </button>
            </div>
            <div class="af-hint">Pressione <kbd>Enter</kbd> para continuar</div>
        </div>
    </div>

    <!-- STEP 1: E-mail -->
    <div class="af-step" id="af-s1">
        <div class="af-step-inner">
            <div class="af-num">02 &nbsp;→</div>
            <p class="af-q">Qual é o seu <strong>melhor e-mail?</strong></p>
            <p class="af-sub">Vamos usar este endereço para entrar em contato com você.</p>
            <input class="af-input" type="email" id="af-email"
                   placeholder="seu@email.com.br" autocomplete="email">
            <div class="af-err" id="af-err-email">Por favor, informe um e-mail válido.</div>
            <div class="af-actions">
                <button class="af-btn-next" onclick="afNext()">
                    Continuar
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </button>
                <button class="af-btn-back" onclick="afBack()">← Voltar</button>
            </div>
            <div class="af-hint">Pressione <kbd>Enter</kbd> para continuar</div>
        </div>
    </div>

    <!-- STEP 2: Empresa -->
    <div class="af-step" id="af-s2">
        <div class="af-step-inner">
            <div class="af-num">03 &nbsp;→</div>
            <p class="af-q">Qual é o nome da sua <strong>empresa?</strong></p>
            <input class="af-input" type="text" id="af-empresa"
                   placeholder="Nome da empresa...">
            <div class="af-err" id="af-err-empresa">Por favor, informe o nome da empresa.</div>
            <div class="af-actions">
                <button class="af-btn-next" onclick="afNext()">
                    Continuar
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </button>
                <button class="af-btn-back" onclick="afBack()">← Voltar</button>
            </div>
            <div class="af-hint">Pressione <kbd>Enter</kbd> para continuar</div>
        </div>
    </div>

    <!-- STEP 3: Site ou Instagram -->
    <div class="af-step" id="af-s3">
        <div class="af-step-inner">
            <div class="af-num">04 &nbsp;→</div>
            <p class="af-q">Qual é o <strong>site ou Instagram</strong> da empresa?</p>
            <p class="af-sub">Pode ser o link do site ou o @ do Instagram — qualquer um serve.</p>
            <input class="af-input" type="text" id="af-siteinsta"
                   placeholder="@empresa ou https://seusite.com.br">
            <div class="af-err" id="af-err-siteinsta">Por favor, informe o site ou Instagram.</div>
            <div class="af-actions">
                <button class="af-btn-next" onclick="afNext()">
                    Continuar
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </button>
                <button class="af-btn-back" onclick="afBack()">← Voltar</button>
            </div>
            <div class="af-hint">Pressione <kbd>Enter</kbd> para continuar</div>
        </div>
    </div>

    <!-- STEP 4: Faturamento (múltipla escolha) -->
    <div class="af-step" id="af-s4">
        <div class="af-step-inner">
            <div class="af-num">05 &nbsp;→</div>
            <p class="af-q">Qual é o <strong>faturamento mensal</strong> estimado da sua empresa?</p>
            <p class="af-sub">Selecione a faixa que melhor representa a situação atual do negócio.</p>
            <div class="af-choices" role="group">
                <?php foreach ( $faturamento_opts as $letra => $texto ) : ?>
                <button class="af-choice" type="button"
                        onclick="afSelectFaturamento(this, <?= esc_js( wp_json_encode( $texto ) ) ?>)">
                    <span class="af-choice-letter"><?= esc_html( $letra ) ?></span>
                    <?= esc_html( $texto ) ?>
                </button>
                <?php endforeach; ?>
            </div>
            <input type="hidden" id="af-faturamento-val" value="">
            <div class="af-err" id="af-err-faturamento">Por favor, selecione uma opção.</div>
            <div class="af-actions" style="margin-top:18px">
                <button class="af-btn-back" onclick="afBack()">← Voltar</button>
            </div>
        </div>
    </div>

    <!-- STEP 5: Sucesso -->
    <div class="af-step af-success-step" id="af-s5">
        <div class="af-step-inner" style="display:flex;flex-direction:column;align-items:center;text-align:center">
            <div class="af-success-icon">✓</div>
            <h2 class="af-success-title">
                Perfeito, <em id="af-nome-ok">!</em>
            </h2>
            <p class="af-success-msg">
                Suas informações chegaram com sucesso.<br>
                Você será redirecionado em instantes para a próxima etapa.
            </p>
            <div class="af-dots">
                <div class="af-dot"></div>
                <div class="af-dot"></div>
                <div class="af-dot"></div>
            </div>
        </div>
    </div>

</div><!-- /.af-wrap -->

<script id="af-js">
(function () {
    'use strict';

    var cur      = 0;
    var TOTAL    = <?= (int) $total_steps ?>;
    var SUCCESS  = <?= (int) $total_steps ?>;
    var API      = '<?= $api_url ?>';
    var RURL     = '<?= $redirect ?>';

    /* ─── Helpers ─────────────────────────────────────── */
    function g(id) { return document.getElementById(id); }

    function setBar(n) {
        var pct = n === 0 ? 0 : Math.round((n / TOTAL) * 100);
        g('af-pbar').style.width = pct + '%';
    }

    function focusStep(n) {
        setTimeout(function () {
            var inp = g('af-s' + n) && g('af-s' + n).querySelector('input,textarea');
            if (inp) inp.focus();
        }, 320);
    }

    /* ─── Transição de step ───────────────────────────── */
    function goTo(next) {
        var c  = g('af-s' + cur);
        var nx = g('af-s' + next);

        c.classList.add('af-exit');
        c.classList.remove('active');
        setTimeout(function () { c.classList.remove('af-exit'); }, 520);

        nx.classList.add('active');
        cur = next;
        setBar(cur);
        focusStep(cur);
    }

    /* ─── Validação ───────────────────────────────────── */
    function validate(n) {
        var rules = [
            { field: 'af-nome',      err: 'af-err-nome',      type: 'text'  },
            { field: 'af-email',     err: 'af-err-email',     type: 'email' },
            { field: 'af-empresa',   err: 'af-err-empresa',   type: 'text'  },
            { field: 'af-siteinsta', err: 'af-err-siteinsta', type: 'text'  },
        ];
        if (n >= rules.length) return true;

        var r   = rules[n];
        var el  = g(r.field);
        var er  = g(r.err);
        var val = (el && el.value) ? el.value.trim() : '';

        if (!val) { er.classList.add('show'); if (el) el.focus(); return false; }
        if (r.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
            er.classList.add('show'); if (el) el.focus(); return false;
        }
        er.classList.remove('show');
        return true;
    }

    function clearErr(n) {
        var ids = ['af-err-nome','af-err-email','af-err-empresa','af-err-siteinsta','af-err-faturamento'];
        if (ids[n]) g(ids[n]).classList.remove('show');
    }

    /* ─── Navegação ───────────────────────────────────── */
    window.afNext = function () {
        if (!validate(cur)) return;
        if (cur < 4) goTo(cur + 1);
    };

    window.afBack = function () {
        if (cur > 0) { clearErr(cur); goTo(cur - 1); }
    };

    /* ─── Seleção de Faturamento (auto-submit) ────────── */
    window.afSelectFaturamento = function (btn, val) {
        document.querySelectorAll('.af-choice').forEach(function (b) {
            b.classList.remove('selected');
        });
        btn.classList.add('selected');
        g('af-faturamento-val').value = val;
        g('af-err-faturamento').classList.remove('show');
        // avança automaticamente após 480ms para o usuário ver a seleção
        setTimeout(afSubmit, 480);
    };

    /* ─── Envio ───────────────────────────────────────── */
    function afSubmit() {
        var fat = g('af-faturamento-val').value;
        if (!fat) { g('af-err-faturamento').classList.add('show'); return; }

        goTo(SUCCESS);

        var nome  = g('af-nome') ? g('af-nome').value.trim() : '';
        var first = nome.split(' ')[0] || 'parceiro';
        var el    = g('af-nome-ok');
        if (el) el.textContent = first + '!';

        var payload = {
            nome:        nome,
            email:       g('af-email')     ? g('af-email').value.trim()     : '',
            empresa:     g('af-empresa')   ? g('af-empresa').value.trim()   : '',
            site_insta:  g('af-siteinsta') ? g('af-siteinsta').value.trim() : '',
            faturamento: fat,
        };

        fetch(API, {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload),
        }).catch(function (e) { console.warn('[Anuve Form]', e); });

        if (RURL) {
            setTimeout(function () { window.location.href = RURL; }, 3200);
        }
    }

    /* ─── Teclado ─────────────────────────────────────── */
    document.addEventListener('keydown', function (e) {
        var wrap = g('af-form-wrap');
        if (!wrap) return;
        if (e.key === 'Enter' && e.target && e.target.tagName === 'INPUT') {
            e.preventDefault();
            afNext();
        }
    });

    /* ─── Init ────────────────────────────────────────── */
    setBar(0);
    // Não focamos no load para evitar scroll automático até o formulário.

}());
</script>
<!-- ══ /Anuve Form ══════════════════════════════════════ -->
    <?php
}
