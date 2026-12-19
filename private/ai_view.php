<?php
$aiState=$_SESSION['ai_result']??null;
unset($_SESSION['ai_result']);
?>
<section class="page-head">
  <div><span class="eyebrow muted">BÚSQUEDA SEMÁNTICA · <?=e(empresa()['corto'])?></span><h1>Asistente de IA</h1>
    <p class="subtitle">Consulta la información de esta empresa. Ollama procesa los datos localmente; no se envían a proveedores externos.</p></div>
</section>
<?php if(is_array($aiState)&&($aiState['empresa']??'')===$empresaKey):?>
  <?php if(isset($aiState['error'])):?>
    <div class="alert error" role="alert"><?=e($aiState['error'])?></div>
  <?php elseif(in_array(($aiState['action']??''),['ai_index','ai_verify'],true)): $report=$aiState['result']['report']??null;?>
    <div class="alert" role="status">
      <?php if(($aiState['action']??'')==='ai_index'):?>Índice actualizado: <?=number_format((int)($aiState['result']['indexed']??0),0,',','.')?> fragmentos vectorizados; <?=number_format((int)($aiState['result']['extracted_documents']??0),0,',','.')?> documentos con texto extraído.<?=!empty($aiState['result']['warnings'])?' Algunos documentos no pudieron extraerse; sus metadatos sí se indexaron.':''?> Los documentos modificados se vuelven a vectorizar al actualizar.
      <?php else:?>Verificación del índice terminada.<?php endif?>
    </div>
    <?php if(is_array($report)):?>
      <section class="card">
        <h2>Cobertura del índice</h2>
        <p><strong><?=$report['verified']?'Índice completo y consistente':'Índice incompleto o inconsistente'?></strong> · <?=number_format((float)($report['coverage_percent']??0),1,',','.')?> % de registros cubiertos.</p>
        <p><?=number_format((int)($report['records_indexed']??0),0,',','.')?> de <?=number_format((int)($report['records_scanned']??0),0,',','.')?> registros; <?=number_format((int)($report['vectors_verified']??0),0,',','.')?> vectores válidos; <?=number_format((int)($report['lexical_entries']??0),0,',','.')?> entradas de búsqueda textual; <?=number_format((int)($report['missing_records']??0),0,',','.')?> registros faltantes.</p>
        <?php if(!empty($report['tables'])):?><p class="hint">Tablas incluidas: <?=e(implode(', ',$report['tables']))?></p><?php endif?>
      </section>
    <?php endif?>
  <?php elseif(isset($aiState['result'])): $result=$aiState['result'];?>
    <?php if(isset($result['answer'])&&empty($result['proposal'])):?><section class="card ai-answer"><h2>Respuesta</h2><?php if(($aiState['question']??'')!==''):?><p class="hint">Pregunta: <?=e($aiState['question'])?></p><?php endif?><p><?=nl2br(e($result['answer']))?></p>
      <?php if(!empty($result['sources'])):
        // Fuentes que la respuesta cita; si no cita ninguna, se listan como revisadas (no la respaldan).
        $cited=array_values(array_filter($result['sources'],fn($source)=>$source['cited']??true));
        $shown=$cited?:$result['sources'];?>
        <h3><?=$cited?'Fuentes citadas':'Fuentes revisadas'?></h3>
        <?php if(!$cited):?><p class="hint">La respuesta no se apoya en ninguna de estas fuentes; son los registros más cercanos que se revisaron.</p><?php endif?>
        <ul><?php foreach($shown as $source):?><li><strong><?=e($source['citation']??'')?> <?=e($source['title']??'')?></strong> <span class="muted"><?=e($source['kind']??'')?></span></li><?php endforeach?></ul><?php endif?>
    </section><?php endif?>
    <?php if(isset($result['table'])&&is_array($result['table'])): $table=$result['table'];?>
      <section class="card"><h2><?=e($table['title']??'Resultados')?></h2>
        <?php if(!empty($table['rows'])):?><div class="table-wrap"><table class="oc-reg"><thead><tr><?php foreach(($table['columns']??[]) as $column):?><th><?=e($column)?></th><?php endforeach?></tr></thead><tbody><?php foreach($table['rows'] as $row):?><tr><?php foreach($row as $value):?><td><?=e($value)?></td><?php endforeach?></tr><?php endforeach?></tbody></table></div>
        <?php else:?><p>No hay registros para mostrar.</p><?php endif?>
        <?php if(!empty($table['truncated'])):?><p class="hint">Se muestran los primeros 100 resultados.</p><?php endif?>
      </section>
    <?php endif?>
    <?php if(isset($result['proposal'])&&is_array($result['proposal'])): $proposal=$result['proposal'];?>
      <section class="card"><h2>Propuesta de borrador</h2>
        <p><?=e($result['answer']??'')?></p>
        <?php if(!empty($result['sources'])):?><h3>Fuente</h3><ul><?php foreach($result['sources'] as $source):?><li><strong><?=e($source['citation']??'')?> <?=e($source['title']??'')?></strong> <span class="muted"><?=e($source['kind']??'')?></span></li><?php endforeach?></ul><?php endif?>
        <p class="hint">Base: <?=e($proposal['number']??'')?> · <?=e($proposal['name']??'')?> · Estado actual: <?=e($proposal['status']??'')?></p>
        <?php if(!empty($proposal['lines'])):?><ul><?php foreach($proposal['lines'] as $line):?><li><?=e($line)?></li><?php endforeach?></ul><?php endif?>
        <?php if($canEdit):?>
          <form method="post" class="stack"><?=csrf()?>
            <input type="hidden" name="id" value="<?=(int)($proposal['budget_id']??0)?>">
            <label for="ai-draft-name">Nombre del borrador<input id="ai-draft-name" name="ai_name" maxlength="120" required value="<?=e(shortText(($proposal['name']??'').' (copia)',120))?>"></label>
            <label for="ai-draft-participants">Participantes/personas previstas<input id="ai-draft-participants" type="number" name="ai_participants" min="0" max="100000" step="1" value="<?=(int)($proposal['suggested_participants']??0)?>"></label>
            <button class="primary" name="action" value="ps_dup">Confirmar y crear borrador editable</button>
          </form>
        <?php endif?>
      </section>
    <?php endif?>
  <?php endif?>
<?php endif?>
<section class="card ai-query">
  <h2>Haz una pregunta</h2>
  <form method="post" class="stack"><?=csrf()?>
    <label for="ai-question">Pregunta sobre documentos, cursos, compras o finanzas</label>
    <textarea id="ai-question" name="question" rows="4" maxlength="2000" required placeholder="Ej.: ¿Qué gastos se registraron para el proyecto…?"></textarea>
    <div class="ai-actions"><button class="primary" name="action" value="ai_ask">Consultar</button>
      <?php if($canEdit):?><button class="ghost" name="action" value="ai_index">Actualizar índice semántico</button><button class="ghost" name="action" value="ai_verify">Verificar cobertura</button><?php endif?>
    </div>
  </form>
  <p class="hint">La primera vez, un administrador o editor debe generar el índice. La búsqueda recupera solo los fragmentos más relevantes y limita el contexto y la respuesta para reducir el uso de tokens. Los registros de autenticación, secretos y configuración interna no se indexan.</p>
</section>
