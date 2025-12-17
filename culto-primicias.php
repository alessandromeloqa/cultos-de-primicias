<?php
/**
 * Plugin Name: Gestão Culto de Primícias
 * Description: Sistema para gerenciar a escolha de dias pelos pastores no culto de primícias (01-12 de janeiro)
 * Version: 1.2
 * Author: Alessandro Melo
 */

if (!defined('ABSPATH')) exit;

class CultoPrimicias {
    
    public function __construct() {
        register_activation_hook(__FILE__, array($this, 'criar_tabela'));
        add_action('admin_menu', array($this, 'adicionar_menu_admin'));
        add_shortcode('formulario_primicias', array($this, 'exibir_formulario'));
        add_action('wp_ajax_salvar_escolha_dia', array($this, 'salvar_escolha_dia'));
        add_action('wp_ajax_nopriv_salvar_escolha_dia', array($this, 'salvar_escolha_dia'));
        add_action('wp_ajax_obter_dias_disponiveis', array($this, 'obter_dias_disponiveis'));
        add_action('wp_ajax_nopriv_obter_dias_disponiveis', array($this, 'obter_dias_disponiveis'));
        add_action('admin_init', array($this, 'processar_exportacao_pdf'));
        add_action('wp_enqueue_scripts', array($this, 'enfileirar_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enfileirar_scripts_admin'));
    }
    
    public function criar_tabela() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $charset = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $tabela (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            dia int(2) NOT NULL,
            nome_pastor varchar(255) NOT NULL,
            data_registro datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY dia (dia)
        ) $charset;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    public function adicionar_menu_admin() {
        add_menu_page('Culto de Primícias', 'Primícias', 'manage_options', 'culto-primicias', 
                      array($this, 'pagina_admin'), 'dashicons-calendar-alt', 30);
    }
    
    public function processar_exportacao_pdf() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'culto-primicias') return;
        if (!isset($_GET['exportar_pdf']) || !current_user_can('manage_options')) return;
        
        check_admin_referer('exportar_primicias_pdf');
        
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $registros = $wpdb->get_results("SELECT * FROM $tabela ORDER BY dia ASC");
        
        $this->gerar_pdf($registros);
        exit;
    }
    
    private function gerar_pdf($registros) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="culto-primicias-' . date('Y-m-d') . '.pdf"');
        
        require_once(plugin_dir_path(__FILE__) . 'fpdf/fpdf.php');
        
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->AddPage();
        
        $ano_evento = $this->obter_ano_evento();
        $pdf->SetFont('Arial', 'B', 18);
        $pdf->Cell(0, 10, utf8_decode('Culto de Primícias ' . $ano_evento), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 8, utf8_decode('Igreja Batista A Vida Só em Jesus'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 6, utf8_decode('Escala de Ministração - 01 a 12 de Janeiro'), 0, 1, 'C');
        $pdf->Ln(5);
        
        $pdf->SetFont('Arial', 'I', 9);
        $pdf->Cell(0, 6, utf8_decode('Relatório gerado em: ' . date('d/m/Y H:i')), 0, 1, 'R');
        $pdf->Ln(5);
        
        $total_dias = count($registros);
        $dias_livres = 12 - $total_dias;
        
        $pdf->SetFillColor(0, 136, 204);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(60, 8, utf8_decode('Dias Reservados:'), 1, 0, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(40, 8, $total_dias . ' de 12', 1, 0, 'C');
        
        $pdf->SetFillColor(0, 136, 204);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(60, 8, utf8_decode('Dias Disponíveis:'), 1, 0, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(30, 8, $dias_livres, 1, 1, 'C');
        $pdf->Ln(8);
        
        if (!empty($registros)) {
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->SetFillColor(0, 136, 204);
            $pdf->SetTextColor(255, 255, 255);
            
            $pdf->Cell(30, 8, 'Dia', 1, 0, 'C', true);
            $pdf->Cell(160, 8, 'Pastor', 1, 1, 'C', true);
            
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Arial', '', 9);
            
            $fill = false;
            foreach ($registros as $reg) {
                $pdf->SetFillColor(245, 245, 245);
                $pdf->Cell(30, 7, str_pad($reg->dia, 2, '0', STR_PAD_LEFT) . '/01/' . $ano_evento, 1, 0, 'C', $fill);
                $pdf->Cell(160, 7, utf8_decode(substr($reg->nome_pastor, 0, 60)), 1, 1, 'L', $fill);
                $fill = !$fill;
            }
        }
        
        $pdf->Output('D', 'culto-primicias-' . date('Y-m-d') . '.pdf');
    }
    
    public function pagina_admin() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        
        // Processar ações
        if (isset($_GET['acao'])) {
            switch ($_GET['acao']) {
                case 'excluir':
                    if (isset($_GET['id'])) {
                        $wpdb->delete($tabela, array('id' => intval($_GET['id'])));
                        echo '<div class="notice notice-success"><p>Registro excluído!</p></div>';
                    }
                    break;
                case 'editar':
                    $this->exibir_formulario_edicao();
                    return;
                case 'adicionar':
                    $this->exibir_formulario_adicionar();
                    return;
            }
        }
        
        // Processar formulários
        if (isset($_POST['salvar_registro'])) {
            $this->processar_formulario_admin();
        }
        
        if (isset($_POST['resetar_tudo'])) {
            $wpdb->query("TRUNCATE TABLE $tabela");
            echo '<div class="notice notice-success"><p>Todos os registros foram resetados!</p></div>';
        }
        
        $registros = $wpdb->get_results("SELECT * FROM $tabela ORDER BY dia ASC");
        $url_exportacao = wp_nonce_url(admin_url('admin.php?page=culto-primicias&exportar_pdf=1'), 'exportar_primicias_pdf');
        $logo_url = plugins_url('logo-ibac.png', __FILE__);
        
        $this->exibir_pagina_principal($registros, $url_exportacao, $logo_url);
    }
    
    private function processar_formulario_admin() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $dia = intval($_POST['dia']);
        $nome = sanitize_text_field($_POST['nome_pastor']);
        
        $query = "SELECT COUNT(*) FROM $tabela WHERE dia = %d";
        if ($id > 0) {
            $query .= " AND id != %d";
            $existe = $wpdb->get_var($wpdb->prepare($query, $dia, $id));
        } else {
            $existe = $wpdb->get_var($wpdb->prepare($query, $dia));
        }
        
        if ($existe > 0) {
            echo '<div class="notice notice-error"><p>Este dia já está ocupado!</p></div>';
            return;
        }
        
        if ($id > 0) {
            $wpdb->update($tabela, array('dia' => $dia, 'nome_pastor' => $nome), array('id' => $id), array('%d', '%s'), array('%d'));
            echo '<div class="notice notice-success"><p>Registro atualizado!</p></div>';
        } else {
            $wpdb->insert($tabela, array('dia' => $dia, 'nome_pastor' => $nome), array('%d', '%s'));
            echo '<div class="notice notice-success"><p>Registro adicionado!</p></div>';
        }
    }
    
    private function exibir_formulario_adicionar() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $dias_ocupados = $wpdb->get_col("SELECT dia FROM $tabela");
        ?>
        <div class="wrap">
            <div style="background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 30px; border-radius: 8px; margin: 20px 0;">
                <h1 style="color: white !important; margin: 0;">Adicionar Novo Registro</h1>
            </div>
            
            <div style="background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); max-width: 600px;">
                <form method="post" action="?page=culto-primicias">
                    <table class="form-table">
                        <tr>
                            <th><label for="dia">Dia *</label></th>
                            <td>
                                <select name="dia" id="dia" required style="width: 100%; padding: 8px;">
                                    <option value="">Selecione um dia</option>
                                    <?php 
                                    $ano_evento = $this->obter_ano_evento();
                                    for ($i = 1; $i <= 12; $i++): ?>
                                        <?php if (!in_array($i, $dias_ocupados)): ?>
                                            <option value="<?php echo $i; ?>">
                                                <?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?>/01/<?php echo $ano_evento; ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="nome_pastor">Nome do Pastor *</label></th>
                            <td>
                                <input type="text" name="nome_pastor" id="nome_pastor" required 
                                       style="width: 100%; padding: 8px;" placeholder="Digite o nome completo">
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <button type="submit" name="salvar_registro" class="button button-primary" 
                                style="background: #0088CC; border-color: #0088CC; padding: 10px 30px;">
                            Salvar Registro
                        </button>
                        <a href="?page=culto-primicias" class="button" style="margin-left: 10px;">Cancelar</a>
                    </p>
                </form>
            </div>
        </div>
        <?php
    }
    
    private function exibir_formulario_edicao() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $id = intval($_GET['id']);
        $registro = $wpdb->get_row($wpdb->prepare("SELECT * FROM $tabela WHERE id = %d", $id));
        
        if (!$registro) {
            echo '<div class="notice notice-error"><p>Registro não encontrado!</p></div>';
            return;
        }
        
        $dias_ocupados = $wpdb->get_col("SELECT dia FROM $tabela WHERE id != $id");
        ?>
        <div class="wrap">
            <div style="background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 30px; border-radius: 8px; margin: 20px 0;">
                <h1 style="color: white !important; margin: 0;">Editar Registro</h1>
            </div>
            
            <div style="background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); max-width: 600px;">
                <form method="post" action="?page=culto-primicias">
                    <input type="hidden" name="id" value="<?php echo $registro->id; ?>">
                    
                    <table class="form-table">
                        <tr>
                            <th><label for="dia">Dia *</label></th>
                            <td>
                                <select name="dia" id="dia" required style="width: 100%; padding: 8px;">
                                    <?php 
                                    $ano_evento = $this->obter_ano_evento();
                                    for ($i = 1; $i <= 12; $i++): ?>
                                        <?php if ($i == $registro->dia || !in_array($i, $dias_ocupados)): ?>
                                            <option value="<?php echo $i; ?>" <?php selected($registro->dia, $i); ?>>
                                                <?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?>/01/<?php echo $ano_evento; ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="nome_pastor">Nome do Pastor *</label></th>
                            <td>
                                <input type="text" name="nome_pastor" id="nome_pastor" required 
                                       value="<?php echo esc_attr($registro->nome_pastor); ?>"
                                       style="width: 100%; padding: 8px;">
                            </td>
                        </tr>
                        <tr>
                            <th>Data de Registro</th>
                            <td><?php echo date('d/m/Y H:i', strtotime($registro->data_registro)); ?></td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <button type="submit" name="salvar_registro" class="button button-primary" 
                                style="background: #0088CC; border-color: #0088CC; padding: 10px 30px;">
                            Atualizar Registro
                        </button>
                        <a href="?page=culto-primicias" class="button" style="margin-left: 10px;">Cancelar</a>
                    </p>
                </form>
            </div>
        </div>
        <?php
    }

    private function exibir_pagina_principal($registros, $url_exportacao, $logo_url) {
        ?>
        <style>
            .ibac-header { background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 30px; border-radius: 8px; margin: 20px 0; display: flex; align-items: center; gap: 20px; }
            .ibac-header img { height: 80px; background: white; padding: 10px; border-radius: 8px; }
            .ibac-header-text h1 { color: white !important; margin: 0 0 10px 0 !important; }
            .ibac-header-text p { margin: 0; opacity: 0.95; font-size: 15px; }
            .ibac-card { background: white; border-left: 4px solid #0088CC; padding: 20px; margin: 20px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
            .ibac-btn-primary { background: #0088CC !important; border-color: #0088CC !important; color: white !important; padding: 10px 20px !important; text-decoration: none !important; border-radius: 4px !important; display: inline-block !important; }
            .ibac-btn-primary:hover { background: #006699 !important; }
        </style>
        <div class="wrap">
            <div class="ibac-header">
                <img src="<?php echo $logo_url; ?>" alt="IBAC" onerror="this.style.display='none'">
                <div class="ibac-header-text">
                    <h1>Gestão do Culto de Primícias <?php echo $this->obter_ano_evento(); ?></h1>
                    <p>Igreja Batista A Vida Só em Jesus - Sistema de Inscrição e Gerenciamento</p>
                </div>
            </div>
            
            <div class="ibac-card">
                <h2 style="margin-top: 0; color: #0088CC;">📋 Instruções</h2>
                <p><strong>Para exibir o formulário em uma página:</strong></p>
                <p>Adicione o shortcode <code style="background: #f0f0f0; padding: 3px 8px; border-radius: 3px;">[formulario_primicias]</code> em qualquer página ou post.</p>
            </div>
            
            <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin: 20px 0;">
                <h2 style="color: #0088CC; margin-top: 0;">📊 Dias Reservados (<?php echo count($registros); ?>/12)</h2>
                
                <div style="margin: 20px 0; display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="?page=culto-primicias&acao=adicionar" class="ibac-btn-primary">
                        <span class="dashicons dashicons-plus" style="vertical-align: middle; margin-right: 5px;"></span>
                        Adicionar Registro
                    </a>
                    
                    <a href="<?php echo esc_url($url_exportacao); ?>" class="ibac-btn-primary">
                        <span class="dashicons dashicons-pdf" style="vertical-align: middle; margin-right: 5px;"></span>
                        Exportar para PDF
                    </a>
                    
                    <form method="post" onsubmit="return confirm('Tem certeza que deseja resetar TODOS os registros?');\" style="display: inline;">
                        <button type="submit" name="resetar_tudo" class="button button-secondary" style="padding: 10px 20px;">
                            <span class="dashicons dashicons-trash" style="vertical-align: middle; margin-right: 5px;"></span>
                            Resetar Todos os Registros
                        </button>
                    </form>
                </div>
            
            <?php if (empty($registros)): ?>
                <div style="background: #fff; padding: 30px; text-align: center; border: 1px solid #ddd; border-radius: 5px;">
                    <p style="font-size: 16px; color: #666;">Nenhum dia foi reservado ainda.</p>
                    <p style="color: #999;">Os registros aparecerão aqui assim que os pastores escolherem seus dias.</p>
                </div>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th style="width: 80px;">Dia</th>
                            <th>Pastor</th>
                            <th>Data do Registro</th>
                            <th style="width: 150px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registros as $reg): ?>
                        <tr>
                            <td><strong><?php echo str_pad($reg->dia, 2, '0', STR_PAD_LEFT); ?>/01/<?php echo $this->obter_ano_evento(); ?></strong></td>
                            <td><?php echo esc_html($reg->nome_pastor); ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($reg->data_registro)); ?></td>
                            <td>
                                <a href="?page=culto-primicias&acao=editar&id=<?php echo $reg->id; ?>" 
                                   class="button button-small" style="margin-right: 5px;">
                                    Editar
                                </a>
                                <a href="?page=culto-primicias&acao=excluir&id=<?php echo $reg->id; ?>" 
                                   class="button button-small"
                                   onclick="return confirm('Deseja realmente excluir este registro?');">
                                    Excluir
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
            
            <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin: 20px 0;">
                <h3 style="color: #0088CC; margin-top: 0;">📅 Calendário Visual</h3>
                <div style="display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; max-width: 800px;">
                    <?php
                    for ($i = 1; $i <= 12; $i++) {
                        $ocupado = false;
                        $pastor = '';
                        foreach ($registros as $reg) {
                            if ($reg->dia == $i) {
                                $ocupado = true;
                                $pastor = $reg->nome_pastor;
                                break;
                            }
                        }
                        $cor = $ocupado ? '#5A6268' : '#0088CC';
                        $status = $ocupado ? 'RESERVADA' : 'DISPONÍVEL';
                        ?>
                        <div style="background: <?php echo $cor; ?>; color: white; padding: 15px; text-align: center; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                            <div style="font-size: 24px; font-weight: bold;"><?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?></div>
                            <div style="font-size: 11px; margin-top: 5px;"><?php echo $status; ?></div>
                            <?php if ($ocupado): ?>
                                <div style="font-size: 10px; margin-top: 3px; opacity: 0.9;"><?php echo esc_html($pastor); ?></div>
                            <?php endif; ?>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
    }

    
    public function exibir_formulario() {
        $logo_url = plugins_url('logo-ibac.png', __FILE__);
        ob_start();
        ?>
        <style>
            #formulario-primicias { max-width: 700px; margin: 40px auto; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
            .ibac-form-header { background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 40px; border-radius: 12px 12px 0 0; text-align: center; }
            .ibac-form-header img { height: 100px; margin-bottom: 20px; background: white; padding: 15px; border-radius: 12px; }
            .ibac-form-header h2 { color: white !important; margin: 0 0 10px 0; font-size: 28px; }
            .ibac-form-header p { margin: 0; opacity: 0.95; font-size: 16px; }
            .ibac-form-body { background: white; padding: 40px; border-radius: 0 0 12px 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
            .form-group { margin-bottom: 25px; }
            .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #333; font-size: 14px; }
            .form-group input { width: 100%; padding: 12px 15px; border: 2px solid #e0e0e0; border-radius: 8px; font-size: 15px; transition: all 0.3s; box-sizing: border-box; }
            .form-group input:focus { outline: none; border-color: #0088CC; box-shadow: 0 0 0 3px rgba(0,136,204,0.1); }
            .dia-botao { padding: 20px; text-align: center; border: 3px solid #e0e0e0; border-radius: 12px; cursor: pointer; transition: all 0.3s; background: white; }
            .dia-botao:hover:not(.ocupado) { border-color: #0088CC; background: #f0f8ff; transform: translateY(-3px); box-shadow: 0 4px 12px rgba(0,136,204,0.2); }
            .dia-botao.selecionado { background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; border-color: #0088CC; transform: translateY(-3px); box-shadow: 0 4px 12px rgba(0,136,204,0.3); }
            .dia-botao.ocupado { background: #f5f5f5; color: #999; cursor: not-allowed; opacity: 0.6; border-color: #d0d0d0; }
            .dia-numero { font-size: 28px; font-weight: bold; margin-bottom: 5px; }
            .dia-status { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; } .dia-nome { font-size: 10px; margin-top: 5px; font-weight: 600; line-height: 1.2; }
            #btn-enviar { width: 100%; padding: 16px; background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; border: none; border-radius: 8px; font-size: 17px; cursor: pointer; font-weight: 600; transition: all 0.3s; text-transform: uppercase; letter-spacing: 0.5px; }
            #btn-enviar:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,136,204,0.4); }
            #btn-enviar:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
            #mensagem-resultado { padding: 15px 20px; margin-bottom: 25px; border-radius: 8px; font-weight: 500; }
            #grade-dias { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
            @media (max-width: 600px) { #grade-dias { grid-template-columns: repeat(2, 1fr); } .ibac-form-header, .ibac-form-body { padding: 25px 20px; } }
        </style>
        <div id="formulario-primicias">
            <div class="ibac-form-header">
                <img src="<?php echo $logo_url; ?>" alt="IBAC" onerror="this.style.display='none'">
                <h2>Escolha seu Dia para Ministrar</h2>
                <p>Culto de Primícias <?php echo $this->obter_ano_evento(); ?> • 01 a 12 de Janeiro</p>
            </div>
            <div class="ibac-form-body">
                <div id="mensagem-resultado" style="display: none;"></div>
                <form id="form-primicias">
                    <div class="form-group">
                        <label>Nomes dos Pastores/12 *</label>
                        <input type="text" id="nome_pastor" name="nome_pastor" required placeholder="Ex: João e Maria">
                    </div>
                    <div class="form-group">
                        <label style="margin-bottom: 15px;">Escolha o Dia *</label>
                        <div id="grade-dias"></div>
                    </div>
                    <input type="hidden" id="dia_escolhido" name="dia_escolhido" value="">
                    <button type="submit" id="btn-enviar">Confirmar Escolha</button>
                </form>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    public function obter_dias_disponiveis() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $registros = $wpdb->get_results("SELECT dia, nome_pastor FROM $tabela");
        $dias_ocupados = array();
        foreach ($registros as $reg) {
            $dias_ocupados[$reg->dia] = $reg->nome_pastor;
        }
        $dias = array();
        for ($i = 1; $i <= 12; $i++) {
            $dias[] = array(
                'dia' => $i, 
                'ocupado' => isset($dias_ocupados[$i]),
                'nome' => isset($dias_ocupados[$i]) ? $dias_ocupados[$i] : ''
            );
        }
        wp_send_json_success($dias);
    }
    
    public function salvar_escolha_dia() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $dia = intval($_POST['dia']);
        $nome = sanitize_text_field($_POST['nome_pastor']);
        $existe = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabela WHERE dia = %d", $dia));
        if ($existe > 0) {
            wp_send_json_error('Este dia já foi escolhido por outro pastor. Por favor, escolha outro dia.');
            return;
        }
        $resultado = $wpdb->insert($tabela, array('dia' => $dia, 'nome_pastor' => $nome), array('%d', '%s'));
        if ($resultado) {
            wp_send_json_success('Dia reservado com sucesso! Obrigado pela confirmação.');
        } else {
            wp_send_json_error('Erro ao salvar. Tente novamente.');
        }
    }
    
    public function enfileirar_scripts() {
        if (has_shortcode(get_post()->post_content, 'formulario_primicias')) {
            wp_enqueue_script('jquery');
            wp_add_inline_script('jquery', $this->obter_script_js());
        }
    }
    
    public function enfileirar_scripts_admin() {}
    
    private function obter_ano_evento() {
        $mes_atual = (int)date('n');
        $ano_atual = (int)date('Y');
        return ($mes_atual >= 1) ? $ano_atual + 1 : $ano_atual;
    }
    
    private function obter_script_js() {
        return "
        jQuery(document).ready(function($) {
            var diaSelecionado = null;
            function carregarDias() {
                $.ajax({
                    url: '" . admin_url('admin-ajax.php') . "',
                    method: 'POST',
                    data: { action: 'obter_dias_disponiveis' },
                    success: function(response) {
                        if (response.success) renderizarDias(response.data);
                    }
                });
            }
            function renderizarDias(dias) {
                var html = '';
                dias.forEach(function(dia) {
                    var classe = dia.ocupado ? 'dia-botao ocupado' : 'dia-botao';
                    var status = dia.ocupado ? 'Reservada' : 'Disponível';
                    var disabled = dia.ocupado ? 'data-disabled=\"true\"' : '';
                    html += '<div class=\"' + classe + '\" data-dia=\"' + dia.dia + '\" ' + disabled + '>';
                    html += '<div class=\"dia-numero\">' + (dia.dia < 10 ? '0' : '') + dia.dia + '</div>';
                    html += '<div class=\"dia-status\">' + status + '</div>';
                    if (dia.ocupado && dia.nome) {
                        html += '<div class=\"dia-nome\">' + dia.nome + '</div>';
                    }
                    html += '</div>';
                });
                $('#grade-dias').html(html);
                $('.dia-botao:not(.ocupado)').on('click', function() {
                    $('.dia-botao').removeClass('selecionado');
                    $(this).addClass('selecionado');
                    diaSelecionado = $(this).data('dia');
                    $('#dia_escolhido').val(diaSelecionado);
                });
            }
            $('#form-primicias').on('submit', function(e) {
                e.preventDefault();
                if (!diaSelecionado) {
                    mostrarMensagem('Por favor, escolha um dia.', 'erro');
                    return;
                }
                var dados = { action: 'salvar_escolha_dia', dia: diaSelecionado, nome_pastor: $('#nome_pastor').val() };
                $('#btn-enviar').prop('disabled', true).text('Enviando...');
                $.ajax({
                    url: '" . admin_url('admin-ajax.php') . "',
                    method: 'POST',
                    data: dados,
                    success: function(response) {
                        if (response.success) {
                            mostrarMensagem(response.data, 'sucesso');
                            $('#form-primicias')[0].reset();
                            diaSelecionado = null;
                            carregarDias();
                        } else {
                            mostrarMensagem(response.data, 'erro');
                        }
                    },
                    error: function() { mostrarMensagem('Erro ao processar requisição.', 'erro'); },
                    complete: function() { $('#btn-enviar').prop('disabled', false).text('Confirmar Escolha'); }
                });
            });
            function mostrarMensagem(texto, tipo) {
                var cor = tipo === 'sucesso' ? '#d4edda' : '#f8d7da';
                var textoCor = tipo === 'sucesso' ? '#155724' : '#721c24';
                $('#mensagem-resultado').css({ 'background-color': cor, 'color': textoCor, 'border': '1px solid ' + (tipo === 'sucesso' ? '#c3e6cb' : '#f5c6cb') }).text(texto).fadeIn();
                setTimeout(function() { $('#mensagem-resultado').fadeOut(); }, 5000);
            }
            carregarDias();
        });
        ";
    }
}

new CultoPrimicias();
