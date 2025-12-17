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
