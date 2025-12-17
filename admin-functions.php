<?php
// Funções administrativas adicionais para o plugin Culto de Primícias

// Processar formulário de adição/edição
function processar_formulario_admin() {
    global $wpdb;
    $tabela = $wpdb->prefix . 'culto_primicias';
    
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $dia = intval($_POST['dia']);
    $nome = sanitize_text_field($_POST['nome_pastor']);
    
    // Verificar se o dia já está ocupado (exceto se for edição do mesmo registro)
    $query = "SELECT COUNT(*) FROM $tabela WHERE dia = %d";
    if ($id > 0) {
        $query .= " AND id != %d";
        $existe = $wpdb->get_var($wpdb->prepare($query, $dia, $id));
    } else {
        $existe = $wpdb->get_var($wpdb->prepare($query, $dia));
    }
    
    if ($existe > 0) {
        echo '<div class="notice notice-error"><p>Este dia já está ocupado!</p></div>';
        return false;
    }
    
    if ($id > 0) {
        // Atualizar
        $resultado = $wpdb->update(
            $tabela,
            array('dia' => $dia, 'nome_pastor' => $nome),
            array('id' => $id),
            array('%d', '%s'),
            array('%d')
        );
        echo '<div class="notice notice-success"><p>Registro atualizado com sucesso!</p></div>';
    } else {
        // Inserir
        $resultado = $wpdb->insert(
            $tabela,
            array('dia' => $dia, 'nome_pastor' => $nome),
            array('%d', '%s')
        );
        echo '<div class="notice notice-success"><p>Registro adicionado com sucesso!</p></div>';
    }
    
    return true;
}

// Formulário de adição
function exibir_formulario_adicionar() {
    global $wpdb;
    $tabela = $wpdb->prefix . 'culto_primicias';
    $dias_ocupados = $wpdb->get_col("SELECT dia FROM $tabela");
    $logo_url = plugins_url('logo-ibac.png', __FILE__);
    ?>
    <div class="wrap">
        <div class="ibac-header" style="background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 30px; border-radius: 8px; margin: 20px 0;">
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
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                    <?php if (!in_array($i, $dias_ocupados)): ?>
                                        <option value="<?php echo $i; ?>">
                                            <?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?>/01/2025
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

// Formulário de edição
function exibir_formulario_edicao() {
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
        <div class="ibac-header" style="background: linear-gradient(135deg, #0088CC 0%, #005A8C 100%); color: white; padding: 30px; border-radius: 8px; margin: 20px 0;">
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
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                    <?php if ($i == $registro->dia || !in_array($i, $dias_ocupados)): ?>
                                        <option value="<?php echo $i; ?>" <?php selected($registro->dia, $i); ?>>
                                            <?php echo str_pad($i, 2, '0', STR_PAD_LEFT); ?>/01/2025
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
