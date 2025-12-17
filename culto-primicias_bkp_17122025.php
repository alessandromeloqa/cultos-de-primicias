<?php
/**
 * Plugin Name: Gestão Culto de Primícias
 * Description: Sistema para gerenciar a escolha de dias pelos pastores no culto de primícias (01-12 de janeiro)
 * Version: 1.1
 * Author: Alessandro Melo
 */

// Evitar acesso direto
if (!defined('ABSPATH')) exit;

class CultoPrimicias {
    
    public function __construct() {
        // Criar tabela no banco de dados
        register_activation_hook(__FILE__, array($this, 'criar_tabela'));
        
        // Adicionar menu no admin
        add_action('admin_menu', array($this, 'adicionar_menu_admin'));
        
        // Registrar shortcode para o formulário
        add_shortcode('formulario_primicias', array($this, 'exibir_formulario'));
        
        // AJAX handlers
        add_action('wp_ajax_salvar_escolha_dia', array($this, 'salvar_escolha_dia'));
        add_action('wp_ajax_nopriv_salvar_escolha_dia', array($this, 'salvar_escolha_dia'));
        add_action('wp_ajax_obter_dias_disponiveis', array($this, 'obter_dias_disponiveis'));
        add_action('wp_ajax_nopriv_obter_dias_disponiveis', array($this, 'obter_dias_disponiveis'));
        
        // Handler para exportação PDF
        add_action('admin_init', array($this, 'processar_exportacao_pdf'));
        
        // Enfileirar scripts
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
        add_menu_page(
            'Culto de Primícias',
            'Primícias',
            'manage_options',
            'culto-primicias',
            array($this, 'pagina_admin'),
            'dashicons-calendar-alt',
            30
        );
    }
    
    public function processar_exportacao_pdf() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'culto-primicias') {
            return;
        }
        
        if (!isset($_GET['exportar_pdf']) || !current_user_can('manage_options')) {
            return;
        }
        
        check_admin_referer('exportar_primicias_pdf');
        
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        $registros = $wpdb->get_results("SELECT * FROM $tabela ORDER BY dia ASC");
        
        $this->gerar_pdf($registros);
        exit;
    }
    
    private function gerar_pdf($registros) {
        // Configurar headers para PDF
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="culto-primicias-' . date('Y-m-d') . '.pdf"');
        
        // Criar PDF usando FPDF (biblioteca leve e sem dependências externas)
        require_once(plugin_dir_path(__FILE__) . 'fpdf/fpdf.php');
        
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->AddPage();
        
        // Título
        $pdf->SetFont('Arial', 'B', 18);
        $pdf->Cell(0, 10, utf8_decode('Culto de Primícias 2026'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 8, utf8_decode('Igreja Batista A Vida Só em Jesus'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 6, utf8_decode('Escala de Ministração - 01 a 12 de Janeiro'), 0, 1, 'C');
        $pdf->Ln(5);
        
        // Data de geração
        $pdf->SetFont('Arial', 'I', 9);
        $pdf->Cell(0, 6, utf8_decode('Relatório gerado em: ' . date('d/m/Y H:i')), 0, 1, 'R');
        $pdf->Ln(5);
        
        // Resumo
        $total_dias = count($registros);
        $dias_livres = 12 - $total_dias;
        
        $pdf->SetFillColor(0, 136, 204); // Azul IBAC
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
        
        // Tabela de registros
        if (!empty($registros)) {
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->SetFillColor(0, 136, 204); // Azul IBAC
            $pdf->SetTextColor(255, 255, 255);
            
            $pdf->Cell(30, 8, 'Dia', 1, 0, 'C', true);
            $pdf->Cell(160, 8, 'Pastor', 1, 1, 'C', true);
            
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Arial', '', 9);
            
            $fill = false;
            foreach ($registros as $reg) {
                $pdf->SetFillColor(245, 245, 245);
                
                $pdf->Cell(30, 7, str_pad($reg->dia, 2, '0', STR_PAD_LEFT) . '/01', 1, 0, 'C', $fill);
                $pdf->Cell(160, 7, utf8_decode($this->truncar_texto($reg->nome_pastor, 60)), 1, 1, 'L', $fill);
                
                $fill = !$fill;
            }
        }
        
        $pdf->Ln(8);
        
        // Calendário Visual
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 8, utf8_decode('Calendário Visual'), 0, 1, 'L');
        $pdf->Ln(2);
        
        $dias_ocupados = array();
        foreach ($registros as $reg) {
            $dias_ocupados[$reg->dia] = true;
        }
        
        $pdf->SetFont('Arial', '', 8);
        $largura_celula = 30;
        $altura_celula = 20;
        $x_inicio = 10;
        $y_inicio = $pdf->GetY();
        
        for ($i = 1; $i <= 12; $i++) {
            $coluna = ($i - 1) % 6;
            $linha = floor(($i - 1) / 6);
            
            $x = $x_inicio + ($coluna * $largura_celula);
            $y = $y_inicio + ($linha * ($altura_celula + 2));
            
            $pdf->SetXY($x, $y);
            
            if (isset($dias_ocupados[$i])) {
                $pdf->SetFillColor(90, 98, 104); // Cinza para ocupado
                $pdf->SetTextColor(255, 255, 255);
            } else {
                $pdf->SetFillColor(0, 136, 204); // Azul IBAC para disponível
                $pdf->SetTextColor(255, 255, 255);
            }
            
            $pdf->Cell($largura_celula, $altura_celula, '', 1, 0, 'C', true);
            
            $pdf->SetXY($x, $y + 3);
            $pdf->SetFont('Arial', 'B', 14);
            $pdf->Cell($largura_celula, 6, str_pad($i, 2, '0', STR_PAD_LEFT), 0, 0, 'C');
            
            $pdf->SetXY($x, $y + 11);
            $pdf->SetFont('Arial', '', 7);
            $status = isset($dias_ocupados[$i]) ? 'OCUPADO' : utf8_decode('DISPONÍVEL');
            $pdf->Cell($largura_celula, 4, $status, 0, 0, 'C');
        }
        
        // Legenda
        $pdf->SetXY(10, $y_inicio + (2 * ($altura_celula + 2)) + 5);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(0, 6, 'Legenda:', 0, 1, 'L');
        
        $pdf->SetFillColor(0, 136, 204); // Azul IBAC
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(15, 6, '', 1, 0, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(40, 6, utf8_decode(' Dias Disponíveis'), 0, 0, 'L');
        
        $pdf->Cell(10, 6, '', 0, 0);
        
        $pdf->SetFillColor(90, 98, 104); // Cinza
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(15, 6, '', 1, 0, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(40, 6, ' Dias Ocupados', 0, 1, 'L');
        
        // Rodapé
        $pdf->SetY(-20);
        $pdf->SetFont('Arial', 'I', 8);
        $pdf->SetTextColor(128, 128, 128);
        $pdf->Cell(0, 10, utf8_decode('Gerado automaticamente pelo Sistema de Gestão do Culto de Primícias'), 0, 0, 'C');
        
        $pdf->Output('D', 'culto-primicias-' . date('Y-m-d') . '.pdf');
    }
    
    private function truncar_texto($texto, $tamanho) {
        if (strlen($texto) > $tamanho) {
            return substr($texto, 0, $tamanho - 3) . '...';
        }
        return $texto;
    }
    
    public function pagina_admin() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        
        // Processar exclusão
        if (isset($_GET['acao']) && $_GET['acao'] === 'excluir' && isset($_GET['id'])) {
            $wpdb->delete($tabela, array('id' => intval($_GET['id'])));
            echo '<div class="notice notice-success"><p>Registro excluído com sucesso!</p></div>';
        }
        
        // Resetar todos os registros
        if (isset($_POST['resetar_tudo'])) {
            $wpdb->query("TRUNCATE TABLE $tabela");
            echo '<div class="notice notice-success"><p>Todos os registros foram resetados!</p></div>';
        }
        
        $registros = $wpdb->get_results("SELECT * FROM $tabela ORDER BY dia ASC");
        $url_exportacao = wp_nonce_url(admin_url('admin.php?page=culto-primicias&exportar_pdf=1'), 'exportar_primicias_pdf');
        $logo_url = plugins_url('logo-ibac.png', __FILE__);
        
        ?>
        <style>
            .ibac-header {
                background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%);
                color: white;
                padding: 30px;
                border-radius: 8px;
                margin: 20px 0;
                display: flex;
                align-items: center;
                gap: 20px;
            }
            .ibac-header img {
                height: 80px;
                background: white;
                padding: 10px;
                border-radius: 8px;
            }
            .ibac-header-text h1 {
                color: white !important;
                margin: 0 0 10px 0 !important;
            }
            .ibac-header-text p {
                margin: 0;
                opacity: 0.95;
                font-size: 15px;
            }
            .ibac-card {
                background: white;
                border-left: 4px solid #0088CC;
                padding: 20px;
                margin: 20px 0;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .ibac-btn-primary {
                background: #0088CC !important;
                border-color: #0088CC !important;
                color: white !important;
                padding: 10px 20px !important;
                text-decoration: none !important;
                border-radius: 4px !important;
                display: inline-block !important;
            }
            .ibac-btn-primary:hover {
                background: #006699 !important;
            }
            .dia-calendario-disponivel {
                background: #0088CC !important;
            }
            .dia-calendario-ocupado {
                background: #5A6268 !important;
            }
        </style>
        <div class="wrap">
            <div class="ibac-header">
                <img src="<?php echo $logo_url; ?>" alt="IBAC" onerror="this.style.display='none'">
                <div class="ibac-header-text">
                    <h1>Gestão do Culto de Primícias 2025</h1>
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
                    <a href="<?php echo esc_url($url_exportacao); ?>" class="ibac-btn-primary">
                        <span class="dashicons dashicons-pdf" style="vertical-align: middle; margin-right: 5px;"></span>
                        Exportar para PDF
                    </a>
                    
                    <form method="post" onsubmit="return confirm('Tem certeza que deseja resetar TODOS os registros?');" style="display: inline;">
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
                            <th style="width: 100px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registros as $reg): ?>
                        <tr>
                            <td><strong><?php echo str_pad($reg->dia, 2, '0', STR_PAD_LEFT); ?>/01/2025</strong></td>
                            <td><?php echo esc_html($reg->nome_pastor); ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($reg->data_registro)); ?></td>
                            <td>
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
                        $status = $ocupado ? 'OCUPADO' : 'DISPONÍVEL';
                        ?>
                        <div class="<?php echo $ocupado ? 'dia-calendario-ocupado' : 'dia-calendario-disponivel'; ?>" 
                             style="background: <?php echo $cor; ?>; color: white; padding: 15px; text-align: center; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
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
            #formulario-primicias {
                max-width: 700px;
                margin: 40px auto;
                padding: 0;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            }
            .ibac-form-header {
                background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%);
                color: white;
                padding: 40px;
                border-radius: 12px 12px 0 0;
                text-align: center;
            }
            .ibac-form-header img {
                height: 100px;
                margin-bottom: 20px;
                background: white;
                padding: 15px;
                border-radius: 12px;
            }
            .ibac-form-header h2 {
                color: white !important;
                margin: 0 0 10px 0;
                font-size: 28px;
            }
            .ibac-form-header p {
                margin: 0;
                opacity: 0.95;
                font-size: 16px;
            }
            .ibac-form-body {
                background: white;
                padding: 40px;
                border-radius: 0 0 12px 12px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            }
            .form-group {
                margin-bottom: 25px;
            }
            .form-group label {
                display: block;
                margin-bottom: 8px;
                font-weight: 600;
                color: #333;
                font-size: 14px;
            }
            .form-group input {
                width: 100%;
                padding: 12px 15px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 15px;
                transition: all 0.3s;
                box-sizing: border-box;
            }
            .form-group input:focus {
                outline: none;
                border-color: #0088CC;
                box-shadow: 0 0 0 3px rgba(0,136,204,0.1);
            }
            .dia-botao {
                padding: 20px;
                text-align: center;
                border: 3px solid #e0e0e0;
                border-radius: 12px;
                cursor: pointer;
                transition: all 0.3s;
                background: white;
            }
            .dia-botao:hover:not(.ocupado) {
                border-color: #0088CC;
                background: #f0f8ff;
                transform: translateY(-3px);
                box-shadow: 0 4px 12px rgba(0,136,204,0.2);
            }
            .dia-botao.selecionado {
                background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%);
                color: white;
                border-color: #0088CC;
                transform: translateY(-3px);
                box-shadow: 0 4px 12px rgba(0,136,204,0.3);
            }
            .dia-botao.ocupado {
                background: #f5f5f5;
                color: #999;
                cursor: not-allowed;
                opacity: 0.6;
                border-color: #d0d0d0;
            }
            .dia-numero {
                font-size: 28px;
                font-weight: bold;
                margin-bottom: 5px;
            }
            .dia-status {
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            #btn-enviar {
                width: 100%;
                padding: 16px;
                background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%);
                color: white;
                border: none;
                border-radius: 8px;
                font-size: 17px;
                cursor: pointer;
                font-weight: 600;
                transition: all 0.3s;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            #btn-enviar:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 16px rgba(0,136,204,0.4);
            }
            #btn-enviar:disabled {
                opacity: 0.6;
                cursor: not-allowed;
                transform: none;
            }
            #mensagem-resultado {
                padding: 15px 20px;
                margin-bottom: 25px;
                border-radius: 8px;
                font-weight: 500;
            }
            #grade-dias {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 12px;
            }
            @media (max-width: 600px) {
                #grade-dias {
                    grid-template-columns: repeat(2, 1fr);
                }
                .ibac-form-header, .ibac-form-body {
                    padding: 25px 20px;
                }
            }
        </style>
        <div id="formulario-primicias">
            <div class="ibac-form-header">
                <img src="<?php echo $logo_url; ?>" alt="IBAC - A Vida Só em Jesus" onerror="this.style.display='none'">
                <h2>Escolha seu Dia para Ministrar</h2>
                <p>Culto de Primícias 2025 • 01 a 12 de Janeiro</p>
            </div>
            
            <div class="ibac-form-body">
                <div id="mensagem-resultado" style="display: none;"></div>
                
                <form id="form-primicias">
                    <div class="form-group">
                        <label>Nome Completo do Pastor *</label>
                        <input type="text" id="nome_pastor" name="nome_pastor" required placeholder="Digite o nome completo">
                    </div>
                    
                    <div class="form-group">
                        <label style="margin-bottom: 15px;">Escolha o Dia *</label>
                        <div id="grade-dias">
                            <!-- Dias serão carregados via AJAX -->
                        </div>
                    </div>
                    
                    <input type="hidden" id="dia_escolhido" name="dia_escolhido" value="">
                    
                    <button type="submit" id="btn-enviar">
                        Confirmar Escolha
                    </button>
                </form>
                
                <div id="loading" style="display: none; text-align: center; margin-top: 20px;">
                    <p style="color: #0088CC;">Carregando...</p>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    public function obter_dias_disponiveis() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        
        $dias_ocupados = $wpdb->get_col("SELECT dia FROM $tabela");
        $dias = array();
        
        for ($i = 1; $i <= 12; $i++) {
            $dias[] = array(
                'dia' => $i,
                'ocupado' => in_array($i, $dias_ocupados)
            );
        }
        
        wp_send_json_success($dias);
    }
    
    public function salvar_escolha_dia() {
        global $wpdb;
        $tabela = $wpdb->prefix . 'culto_primicias';
        
        $dia = intval($_POST['dia']);
        $nome = sanitize_text_field($_POST['nome_pastor']);
        
        // Verificar se o dia ainda está disponível
        $existe = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabela WHERE dia = %d", $dia));
        
        if ($existe > 0) {
            wp_send_json_error('Este dia já foi escolhido por outro pastor. Por favor, escolha outro dia.');
            return;
        }
        
        // Inserir no banco
        $resultado = $wpdb->insert(
            $tabela,
            array(
                'dia' => $dia,
                'nome_pastor' => $nome
            ),
            array('%d', '%s')
        );
        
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
    
    public function enfileirar_scripts_admin() {
        // Scripts para o admin se necessário
    }
    
    private function obter_script_js() {
        return "
        jQuery(document).ready(function($) {
            var diaSelecionado = null;
            
            // Carregar dias disponíveis
            function carregarDias() {
                $.ajax({
                    url: '" . admin_url('admin-ajax.php') . "',
                    method: 'POST',
                    data: {
                        action: 'obter_dias_disponiveis'
                    },
                    success: function(response) {
                        if (response.success) {
                            renderizarDias(response.data);
                        }
                    }
                });
            }
            
            function renderizarDias(dias) {
                var html = '';
                dias.forEach(function(dia) {
                    var classe = dia.ocupado ? 'dia-botao ocupado' : 'dia-botao';
                    var status = dia.ocupado ? 'Ocupado' : 'Disponível';
                    var disabled = dia.ocupado ? 'data-disabled=\"true\"' : '';
                    
                    html += '<div class=\"' + classe + '\" data-dia=\"' + dia.dia + '\" ' + disabled + '>';
                    html += '<div class=\"dia-numero\">' + (dia.dia < 10 ? '0' : '') + dia.dia + '</div>';
                    html += '<div class=\"dia-status\">' + status + '</div>';
                    html += '</div>';
                });
                
                $('#grade-dias').html(html);
                
                // Adicionar evento de clique
                $('.dia-botao:not(.ocupado)').on('click', function() {
                    $('.dia-botao').removeClass('selecionado');
                    $(this).addClass('selecionado');
                    diaSelecionado = $(this).data('dia');
                    $('#dia_escolhido').val(diaSelecionado);
                });
            }
            
            // Enviar formulário
            $('#form-primicias').on('submit', function(e) {
                e.preventDefault();
                
                if (!diaSelecionado) {
                    mostrarMensagem('Por favor, escolha um dia.', 'erro');
                    return;
                }
                
                var dados = {
                    action: 'salvar_escolha_dia',
                    dia: diaSelecionado,
                    nome_pastor: $('#nome_pastor').val()
                };
                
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
                    error: function() {
                        mostrarMensagem('Erro ao processar requisição.', 'erro');
                    },
                    complete: function() {
                        $('#btn-enviar').prop('disabled', false).text('Confirmar Escolha');
                    }
                });
            });
            
            function mostrarMensagem(texto, tipo) {
                var cor = tipo === 'sucesso' ? '#d4edda' : '#f8d7da';
                var textoCor = tipo === 'sucesso' ? '#155724' : '#721c24';
                
                $('#mensagem-resultado')
                    .css({
                        'background-color': cor,
                        'color': textoCor,
                        'border': '1px solid ' + (tipo === 'sucesso' ? '#c3e6cb' : '#f5c6cb')
                    })
                    .text(texto)
                    .fadeIn();
                
                setTimeout(function() {
                    $('#mensagem-resultado').fadeOut();
                }, 5000);
            }
            
            // Inicializar
            carregarDias();
        });
        ";
    }
}

// Inicializar o plugin
new CultoPrimicias();