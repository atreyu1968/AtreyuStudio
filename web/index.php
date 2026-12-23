<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Atreyu EPUB Studio</title><link rel="icon" href="assets/favicon.ico" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png"><link rel="manifest" href="site.webmanifest"><meta name="theme-color" content="#000000"><link rel="stylesheet" href="app.css?v=1.6.5"><link rel="stylesheet" href="creative.css?v=3.0.0-rc3"></head>
<body>
<div id="toast" class="toast" hidden></div>
<section id="setupView" class="auth-view" hidden><div class="auth-card"><img src="assets/atreyu-logo.png" alt="Atreyu" class="auth-logo"><h1>Atreyu EPUB Studio</h1><p>Primera configuración. Crea la cuenta administradora.</p><form id="setupForm"><label>Usuario<input name="username" required minlength="3" autocomplete="username"></label><label>Contraseña<input name="password" type="password" required minlength="10" autocomplete="new-password"></label><button class="primary" type="submit">Configurar aplicación</button></form><p class="hint">La contraseña debe tener al menos 10 caracteres.</p></div></section>
<section id="loginView" class="auth-view" hidden><div class="auth-card"><img src="assets/atreyu-logo.png" alt="Atreyu" class="auth-logo"><h1>Atreyu EPUB Studio</h1><p>Acceso al estudio editorial.</p><form id="loginForm"><label>Usuario<input name="username" required autocomplete="username"></label><label>Contraseña<input name="password" type="password" required autocomplete="current-password"></label><button class="primary" type="submit">Entrar</button></form></div></section>
<div id="appView" hidden>
<header class="topbar"><div class="brand"><img src="assets/atreyu-logo.png" alt="Atreyu"><div><strong>Atreyu EPUB Studio</strong><span>cPanel Edition · 3.0 RC3</span></div></div><button id="logoutBtn" class="ghost">Cerrar sesión</button></header>
<nav class="tabs"><button type="button" data-tab="creative" title="Estudio creativo"><span>Estudio creativo</span></button><button data-tab="book" class="active">Nuevo libro</button><button data-tab="publications">Calendario de publicación</button><button data-tab="print">Impresión KDP</button><button data-tab="publishers">Editoriales</button><button data-tab="people">Autores y series</button><button data-tab="history">Historial</button><button data-tab="settings">Ajustes</button></nav>
<main>
<section id="tab-creative" class="tab-panel creative-workspace">
  <div class="section-head"><div><h1>Estudio creativo</h1><p>Proyectos literarios, memoria narrativa y producción editorial.</p></div><button id="crRefresh" class="secondary">Actualizar</button></div>
  <div class="cr-layout">
    <aside class="card cr-sidebar"><h2>Mis novelas</h2><select id="crProjects" size="6" aria-label="Proyectos"></select><h3>Nueva novela</h3><label>Título<input id="crTitle"></label><label>Autor<input id="crAuthor" value="Javier González"></label><label>Capítulos<input id="crTarget" type="number" min="1" max="100" value="36"></label><label>Palabras objetivo<input id="crWords" type="number" min="500" max="500000" value="100000"></label><button id="crCreate" class="primary">Crear proyecto</button></aside>
    <div id="crMain" hidden>
      <div class="card"><h2 id="crHeading"></h2><div class="cr-stats"><div><small>Progreso</small><strong id="crProgress"></strong></div><div><small>Consumo estimado</small><strong id="crSpent"></strong></div><div><small>Estado</small><strong id="crStatus"></strong></div></div><progress id="crBar" max="100" value="0"></progress><p id="crWarning" class="hint"></p><div class="cr-actions"><button class="secondary" id="crDownload">Manuscrito Markdown</button><button class="secondary" id="crExport">Proyecto JSON</button><button class="secondary" id="crSend">Enviar al editor EPUB</button></div></div>
      <nav class="cr-tabs" aria-label="Secciones creativas"><button data-cr="plan">Plan y biblia</button><button data-cr="write">Escritura</button><button data-cr="memory">Memoria</button><button data-cr="prompts">Prompts y revisión</button><button data-cr="bench">Benchmark</button><button data-cr="budget">API y costes</button></nav>
      <div class="card cr-pane" data-cr-pane="plan">
        <h2>Plan narrativo</h2><p class="hint">Aprueba la biblia y la escaleta antes de escribir. Tras la aprobación no pueden editarse sin reabrir.</p><div id="crFields"></div><div class="cr-actions"><button class="primary" id="crSavePlan">Guardar plan</button><button class="secondary" id="crApprovePlan">Aprobar plan</button><button class="secondary" id="crReopen">Reabrir fase creativa</button></div>
      </div>
      <div class="card cr-pane" data-cr-pane="write" hidden>
        <h2>Escritura encadenada</h2><label>Capítulo<select id="crChapter"></select></label><div class="form-pair"><label>Palabras mínimas<input id="crMin" type="number" min="100" value="200"></label><label>Contexto máximo (caracteres)<input id="crLimit" type="number" min="10000" max="500000" value="90000"></label></div><label>Objetivo específico del capítulo<textarea id="crTask" rows="3"></textarea></label><label>Contexto<select id="crContextMode"><option value="memory">Memoria Atreyu (recuperación léxica)</option><option value="summary">Canon, fichas y capítulos recientes</option><option value="full">Manuscrito acumulado</option></select></label><div class="cr-actions"><button id="crBuildPrompt" class="primary">Preparar prompt de escritura</button><button id="crBlock" class="secondary">Ejecutar resto del bloque por API</button></div><label>Capítulo íntegro (Markdown)<textarea id="crChapterText" rows="17" placeholder="## Capítulo 1. Título"></textarea></label><div class="cr-actions"><button id="crLoadResponse" class="secondary">Usar última respuesta</button><button id="crSaveChapter" class="primary">Validar y guardar capítulo</button><button id="crApprove" class="secondary">Aprobar manuscrito</button></div><p id="crChapterInfo" class="hint"></p>
      </div>
      <div class="card cr-pane" data-cr-pane="memory" hidden><h2>Registro de continuidad</h2><p class="hint">Cada hecho debe tener una cita literal del texto original. La recuperación no considera válidas las citas que hayan desaparecido tras una revisión.</p><label>Capítulo de origen<input id="crFactChapter" type="number" min="1" value="1"></label><label>Tipo<select id="crFactKind"><option>acontecimiento</option><option>personaje</option><option>cronologia</option><option>pista</option><option>conocimiento</option><option>estilo</option></select></label><label>Hecho o conocimiento<textarea id="crFact" rows="2"></textarea></label><label>Cita literal<textarea id="crQuote" rows="3"></textarea></label><div class="cr-actions"><button id="crSaveFact" class="primary">Registrar evidencia</button><button id="crAutoMemory" class="secondary">Extraer memoria mediante API</button><button id="crReviewMemory" class="secondary">Marcar memoria revisada</button></div><div id="crFacts"></div></div>
      <div class="card cr-pane" data-cr-pane="prompts" hidden><h2>Consola del Método Atreyu</h2><label>Prompt<select id="crPromptSelect"></select></label><label>Instrucciones adicionales<textarea id="crExtra" rows="3"></textarea></label><label>Alcance<select id="crScope"><option value="plan">Plan y biblia</option><option value="chapter">Capítulo seleccionado</option><option value="full">Manuscrito completo</option></select></label><button id="crPrepare" class="primary">Preparar prompt</button><label>Prompt listo para copiar o ejecutar<textarea id="crPrompt" rows="12"></textarea></label><div class="cr-actions"><button id="crCopy" class="secondary">Copiar</button><button id="crRun" class="primary">Ejecutar con API</button></div><label>Resultado manual o API<textarea id="crResult" rows="15"></textarea></label><button id="crSaveReport" class="secondary">Guardar informe</button><div id="crReports"></div></div>
      <div class="card cr-pane" data-cr-pane="bench" hidden><h2>Evaluación ciega</h2><p class="hint">El último telegrama · Lisboa, 1943. Compara el mismo prompt y contexto. Los resultados se identifican con códigos hasta que se decida revelar el modelo.</p><label>Prueba<select id="crTest"><option>1 · Capítulo inicial</option><option>2 · Diálogo y emoción</option><option>3 · Bloque de seis capítulos</option><option>4 · Auditoría con errores conocidos</option><option>5 · Reescritura</option><option>6 · Recuperación capítulo 1 → 30</option><option>7 · Cambio de modelo</option></select></label><button id="crTestPrompt" class="secondary">Preparar prompt de prueba</button><label>Modelo (oculto durante evaluación)<input id="crBenchModel"></label><label>Texto a evaluar<textarea id="crBenchText" rows="8"></textarea></label><button id="crBenchAdd" class="primary">Añadir candidato anónimo</button><label>Candidato<select id="crCandidate"></select></label><pre id="crBlindText"></pre><div id="crRubric"></div><label>Observaciones<textarea id="crBenchNote" rows="2"></textarea></label><div class="cr-actions"><button id="crScore" class="primary">Guardar evaluación</button><button id="crReveal" class="secondary">Revelar resultados</button></div><div id="crResults"></div></div>
      <div class="card cr-pane" data-cr-pane="budget" hidden><h2>Proveedores y presupuesto</h2><p class="hint" id="crCurl"></p><label>Límite por novela (€)<input id="crBudget" type="number" min="0" max="1000" step=".01"></label><button id="crSaveBudget" class="secondary">Guardar límite</button><label>Proveedor<select id="crProvider"></select></label><label>Identificador exacto del modelo<input id="crModel" placeholder="Modelo habilitado en tu cuenta"></label><label>Clave API (solo esta sesión; no se guarda en proyecto)<input id="crKey" type="password" autocomplete="off"></label><div class="form-pair"><label>Tarifa máxima entrada €/M<input id="crRateIn" type="number" min="0" step=".0001" value="0"></label><label>Tarifa máxima salida €/M<input id="crRateOut" type="number" min="0" step=".0001" value="0"></label></div><label>Máximo de tokens de salida<input id="crMax" type="number" min="64" max="32768" value="8192"></label><p class="hint">Introduce tarifas vigentes en euros, con margen, impuestos y cambio si corresponde. No se asignan tarifas inventadas. La reserva se basa en bytes UTF-8 y salida máxima; no es una cotización del proveedor. En errores inciertos conserva la reserva. Local sólo con Ollama o LM Studio en el equipo servidor.</p><button id="crQuoteCost" class="secondary">Estimar coste del prompt</button><p id="crCost"></p><div id="crLedger"></div></div>
    </div>
  </div>
  <div role="status" id="crMessage" class="cr-message"></div>
</section>


<section class="tab-panel active" id="tab-book">
  <div class="hero"><div><p class="eyebrow">PRODUCCIÓN EPUB 3</p><h1>Maquetación editorial automática</h1><p>Selecciona idioma, editorial y manuscrito. La aplicación genera el EPUB, lo valida y conserva el proyecto en el servidor.</p></div><div class="status-badge" id="diagnosticsBadge">Comprobando servidor…</div></div>
  <form id="bookForm" class="grid-form" enctype="multipart/form-data">
    <div class="card span-2"><h2>1. Manuscrito</h2><label class="dropzone">Archivo Markdown (.md)<input type="file" name="manuscript" id="manuscript" accept=".md,text/markdown,text/plain" required><span id="manuscriptLabel">Seleccionar manuscrito</span></label><button type="button" id="analyzeBtn" class="secondary">Analizar manuscrito</button><div id="analysisBox" class="analysis" hidden></div></div>
    <div class="card"><h2>2. Idioma y editorial</h2><label>Idioma<select name="language" id="languageSelect" required></select></label><label>Editorial<select name="publisher_id" id="publisherSelect" required></select></label><div id="publisherMini" class="publisher-mini"></div><p class="hint">Solo aparecen las editoriales asignadas al idioma elegido.</p></div>
    <div class="card"><h2>3. Datos del libro</h2><label>Título<input name="title" id="bookTitle" placeholder="Se completa al analizar"></label><label>Autor visible / seudónimo<input name="author_name" id="authorName" placeholder="Se completa al analizar"></label><label>Perfil de autor<select name="author_id" id="authorSelect"><option value="">Sin perfil</option></select></label><label>Serie<select name="series_id" id="seriesSelect"><option value="">Ninguna</option></select></label><label>Año de publicación<input type="number" name="year" id="yearInput" min="1900" max="2200" required></label></div>
    <div class="card"><h2>4. Salida</h2><div class="choice-row"><label class="choice"><input type="radio" name="mode" value="kdp" checked><span><strong>KDP</strong><small>Sin portada comercial dentro del EPUB</small></span></label><label class="choice"><input type="radio" name="mode" value="final"><span><strong>EPUB final</strong><small>Con portada comercial incorporada</small></span></label></div><div id="coverWrap" hidden><label>Portada (JPG, PNG o WEBP)<input type="file" name="cover" id="coverInput" accept="image/jpeg,image/png,image/webp"></label></div><label class="check"><input type="checkbox" name="save_manuscript" id="saveManuscript" checked> Guardar el manuscrito en el servidor</label></div>
    <div class="card"><h2>5. Web final</h2><label><input type="radio" name="website_mode" value="author" checked> Web del autor</label><label><input type="radio" name="website_mode" value="series"> Web de la serie</label><label><input type="radio" name="website_mode" value="custom"> URL personalizada</label><label id="customWebWrap" hidden>URL<input type="url" name="custom_website" id="customWebsite" placeholder="https://..."></label><div id="websitePreview" class="hint">Se utilizará la web configurada en el perfil seleccionado.</div></div>
    <div class="card"><h2>6. Declaración legal</h2><label>Naturaleza de la obra<select name="legal_notice_mode" id="legalNoticeMode" required><option value="">— Selecciona la naturaleza de la obra —</option><option value="fiction">Ficción</option><option value="historical">Novela / ficción histórica</option><option value="none">Sin declaración sobre ficción y realidad</option><option value="custom">Texto personalizado</option></select></label><div id="legalNoticeHelp" class="hint">Para novela histórica se distinguirán expresamente los personajes y hechos reales de la recreación literaria.</div><label id="legalNoticeCustomWrap" hidden>Declaración personalizada<textarea name="legal_notice_custom" id="legalNoticeCustom" rows="5" placeholder="Escriba la declaración legal que debe aparecer en la página de derechos."></textarea></label></div>
    <div class="card span-2 build-card"><div><h2>Generar EPUB</h2><p>Se añadirá automáticamente la página de derechos adaptada al tipo de obra, índice, NAV, NCX, portadillas de partes, fechas/localizaciones de apertura, capitulares, logotipo de la editorial y página final de agradecimiento y solicitud de reseña honesta en el idioma elegido.</p></div><button class="primary big" id="generateBtn" type="submit">Generar EPUB</button></div>
  </form>
  <div id="buildResult" class="result-card" hidden></div>
</section>


<section class="tab-panel" id="tab-print">
 <div class="section-head"><div><p class="eyebrow">EDICIÓN IMPRESA KDP</p><h1>Preparar tapa blanda y tapa dura</h1><p>El programa genera primero el interior de impresión en el formato estándar <strong>6 × 9 pulgadas (152,4 × 228,6 mm)</strong>, obtiene el número real de páginas del PDF y calcula automáticamente las dos cubiertas.</p></div></div>
 <div class="print-warning"><strong>Flujo automático:</strong> no introduzcas el número de páginas ni las dimensiones. Se calculan desde el PDF interior real. El mismo interior 6×9 se utiliza para tapa blanda y tapa dura.</div>
 <div class="print-warning"><strong>Comprobación final KDP:</strong> el PDF interior se genera con fuentes PDF estándar. Antes de publicar, pásalo por el Previsualizador de impresión de KDP y verifica especialmente la comprobación de fuentes incrustadas, ya que KDP exige que las fuentes del interior estén incrustadas.</div>
 <div class="two-col print-layout">
  <div class="card">
   <h2>1. Preparar edición impresa</h2>
   <form id="printAutoForm" enctype="multipart/form-data">
    <label>EPUB / proyecto<select id="printBuildSelect" name="build_id" required><option value="">Seleccionar libro</option></select></label>
    <div class="standard-trim-box"><span>Formato fijo</span><strong>6 × 9 in</strong><small>152,4 × 228,6 mm · vertical · sin sangrado interior</small></div>
    <div class="form-pair"><label>Papel<select id="printPaper" name="paper"><option value="cream" selected>Crema · recomendado novela</option><option value="white">Blanco</option></select></label><label>Acabado de cubierta<select id="printFinish" name="finish"><option value="matte" selected>Mate</option><option value="glossy">Brillante</option></select></label></div>
    <fieldset class="back-cover-fieldset"><legend>Composición tipográfica</legend>
      <label>Alineación del texto<select id="printAlignment"><option value="justify" selected>Justificada a ambos lados</option><option value="left">Alineada a la izquierda</option></select></label>
      <div class="check-grid compact-checks"><label><input id="printHyphenation" type="checkbox" checked> Separación silábica automática según idioma</label><label><input id="printWidows" type="checkbox" checked> Control de viudas y huérfanas</label></div>
      <label>Máximo de líneas consecutivas con guion<select id="printMaxHyphens"><option value="1">1</option><option value="2" selected>2</option><option value="3">3</option></select></label>
      <p class="hint">Fuentes Liberation Serif incrustadas. Márgenes alternos con holgura KDP y comprobación de los límites antes de guardar. El manuscrito original no se modifica.</p>
    </fieldset>
    <label>Portada frontal del eBook (JPG/PNG/WEBP)<input id="printFrontCover" name="front_cover" type="file" accept="image/jpeg,image/png,image/webp"></label>
    <fieldset class="back-cover-fieldset"><legend>Contraportada</legend>
      <label>Diseño<select id="printBackCoverMode" name="back_cover_mode"><option value="editorial" selected>Editorial · reseña + autor</option><option value="minimal">Minimal · fondo negro y zona de código</option></select></label>
      <label>Reseña breve / texto de contraportada<textarea id="printBookReview" name="book_review" rows="6" maxlength="1800" placeholder="Texto breve del libro. Se incluirá literalmente en el prompt de cubierta."></textarea></label>
      <div class="check-grid compact-checks">
        <label><input id="printUseAuthorPhoto" type="checkbox" checked> Incluir imagen del autor</label>
        <label><input id="printUseAuthorBio" type="checkbox" checked> Incluir biografía del autor</label>
      </div>
      <div id="printAuthorAssets" class="author-assets-status hint">Selecciona un libro para comprobar la foto y biografía disponibles.</div>
      <p class="hint">La zona inferior derecha queda siempre libre para el código de barras de KDP. El sello del lomo se utiliza en blanco sobre el fondo negro.</p>
    </fieldset>
    <label>Manuscrito Markdown de respaldo <span class="hint-inline">solo si el proyecto no lo conserva</span><input id="printManuscript" name="manuscript" type="file" accept=".md,text/markdown,text/plain"></label>
    <p class="hint">La aplicación reutiliza automáticamente el manuscrito guardado con el EPUB. El sello se toma de la editorial asociada.</p>
    <button id="preparePrintBtn" class="primary" type="button">Generar interior y calcular todo</button>
   </form>
   <div id="printProgress" class="analysis" hidden></div>
  </div>
  <div class="card">
    <h2>2. Resultado automático</h2>
    <div id="printDimensions" class="print-dimensions"><p class="hint">Selecciona un libro y pulsa «Generar interior y calcular todo».</p></div>
    <div id="printDownloadActions" class="actions wrap-actions" hidden></div>
    <p class="hint">El PDF interior generado es el que determina el recuento de páginas empleado para el lomo y las cubiertas.</p>
  </div>
 </div>
 <div class="two-col print-layout">
  <div class="card">
    <div class="table-title-row"><div><h2>Prompt tapa blanda</h2><p class="hint">Medidas calculadas con la fórmula oficial KDP.</p></div><div class="actions"><button id="copyPaperbackPrompt" class="secondary" type="button">Copiar</button><button id="downloadPaperbackPrompt" class="secondary" type="button">Descargar .txt</button></div></div>
    <textarea id="paperbackPrompt" rows="25" readonly placeholder="Se generará automáticamente..."></textarea>
  </div>
  <div class="card">
    <div class="table-title-row"><div><h2>Prompt tapa dura</h2><p class="hint">Se genera cuando el número de páginas admite tapa dura KDP.</p></div><div class="actions"><button id="copyHardcoverPrompt" class="secondary" type="button">Copiar</button><button id="downloadHardcoverPrompt" class="secondary" type="button">Descargar .txt</button></div></div>
    <textarea id="hardcoverPrompt" rows="25" readonly placeholder="Se generará automáticamente..."></textarea>
  </div>
 </div>
 <div class="card">
   <div class="table-title-row"><div><h2>Ediciones impresas preparadas</h2><p class="hint">Cada ficha conserva el PDF interior, el recuento real y las medidas de ambas cubiertas.</p></div><div class="filter-inline"><input id="printSearch" type="search" placeholder="Buscar título, autor o editorial"></div></div>
   <div class="table-wrap"><table><thead><tr><th>Libro</th><th>Páginas</th><th>Medianil</th><th>Tapa blanda</th><th>Tapa dura</th><th></th></tr></thead><tbody id="printPackageBody"></tbody></table></div>
 </div>
</section>

<section class="tab-panel" id="tab-publications">
 <div class="section-head"><div><p class="eyebrow">PLAN EDITORIAL</p><h1>Calendario de publicación</h1><p>Consulta y planifica las publicaciones en EPUB, tapa blanda y tapa dura. Cada edición impresa conserva sus fechas, datos comerciales e historial de cambios.</p></div></div>
 <div id="publicationStats" class="stats-grid"></div>
 <div class="card filter-card">
   <div class="filter-grid calendar-filter-grid">
     <label>Buscar<input id="calendarSearch" type="search" placeholder="Título, autor o editorial"></label>
     <label>Formato<select id="calendarFormat"><option value="">Todos</option><option value="epub">EPUB</option><option value="paperback">Tapa blanda</option><option value="hardcover">Tapa dura</option></select></label>
     <label>Estado<select id="calendarStatus"><option value="">Todos</option><option value="published">Publicado</option><option value="preorder">Preventa (EPUB)</option><option value="unpublished">No publicado</option><option value="planned">Planificado</option><option value="review">En revisión KDP</option><option value="rejected">Requiere correcciones</option><option value="withdrawn">Retirado</option></select></label>
     <label>Idioma<select id="calendarLanguage"><option value="">Todos</option></select></label>
     <label>Editorial<select id="calendarPublisher"><option value="">Todas</option></select></label>
     <label>Autor<select id="calendarAuthor"><option value="">Todos</option></select></label>
     <label>Serie<select id="calendarSeries"><option value="">Todas</option></select></label>
   </div>
   <div class="filter-actions"><button class="secondary" id="clearCalendarFilters" type="button">Limpiar filtros</button><span id="calendarCount" class="hint"></span></div>
 </div>
 <div class="card calendar-card">
   <div class="calendar-head"><button class="secondary" id="calendarPrev" type="button">← Mes anterior</button><div><h2 id="calendarMonthLabel"></h2><button class="link-button" id="calendarToday" type="button">Ir a hoy</button></div><button class="secondary" id="calendarNext" type="button">Mes siguiente →</button></div>
   <div class="calendar-weekdays"><span>Lun</span><span>Mar</span><span>Mié</span><span>Jue</span><span>Vie</span><span>Sáb</span><span>Dom</span></div>
   <div id="calendarGrid" class="calendar-grid"></div>
 </div>
 <div class="card"><div class="table-title-row"><h2>Agenda del mes</h2><span id="agendaCount" class="hint"></span></div><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Estado</th><th>Libro</th><th>Idioma</th><th>Editorial</th><th>Formato</th><th></th></tr></thead><tbody id="agendaBody"></tbody></table></div></div>
 <div class="card publication-catalog"><div class="table-title-row"><div><h2>Seguimiento de publicaciones</h2><p class="hint">Incluye ediciones sin fecha. Los estados de impresión se registran manualmente y no dependen de la generación del PDF.</p></div><div class="actions"><button type="button" class="secondary" id="exportPublicationCsv">Exportar CSV</button><span id="publicationCatalogCount" class="hint"></span></div></div><div class="table-wrap"><table><thead><tr><th>Libro / idioma</th><th>Formato</th><th>Estado</th><th>Fecha prevista</th><th>Fecha real</th><th>ISBN / ASIN</th><th>Último cambio</th><th></th></tr></thead><tbody id="publicationCatalogBody"></tbody></table></div></div>
 <div class="card publication-catalog"><div class="table-title-row"><div><h2>Historial de publicaciones impresas</h2><p class="hint">Registro cronológico de cambios de estado, fechas y datos. Aplica los filtros anteriores.</p></div><div class="actions"><button type="button" class="secondary" id="exportPublicationAuditCsv">Exportar historial CSV</button><span id="publicationAuditCount" class="hint"></span></div></div><div class="table-wrap"><table><thead><tr><th>Registrado</th><th>Libro</th><th>Formato</th><th>Estado anterior → nuevo</th><th>Cambios</th><th></th></tr></thead><tbody id="publicationAuditBody"></tbody></table></div></div>
</section>

<section class="tab-panel" id="tab-publishers">
 <div class="section-head"><div><p class="eyebrow">PERFILES EDITORIALES</p><h1>Editoriales por idioma</h1><p>Cada idioma puede disponer de una o varias editoriales. Una misma editorial puede estar asociada a varios idiomas.</p></div><button class="secondary" id="newPublisherBtn">Nueva editorial</button></div>
 <div id="languagePublisherMap" class="lang-map"></div>
 <div class="card filter-card"><div class="filter-grid compact-filters"><label>Buscar editorial<input id="publisherSearch" type="search" placeholder="Nombre o titular"></label><label>Idioma<select id="publisherFilterLanguage"><option value="">Todos los idiomas</option></select></label></div><div class="filter-actions"><button id="clearPublisherFilters" type="button" class="secondary">Limpiar</button><span id="publisherCount" class="hint"></span></div></div>
 <div class="two-col"><div class="card"><h2 id="publisherFormTitle">Nueva editorial</h2><form id="publisherForm" enctype="multipart/form-data"><input type="hidden" name="id" id="publisherId"><label>Nombre de la editorial<input name="name" id="publisherName" required></label><label>Titular del copyright<input name="copyright_holder" id="publisherHolder" required></label><label>Logotipo normal<input type="file" name="logo" id="publisherLogo" accept="image/jpeg,image/png,image/webp"></label>
<label>Sello blanco para cubiertas oscuras<input type="file" name="white_logo" id="publisherWhiteLogo" accept="image/jpeg,image/png,image/webp"><span class="hint-inline">Preferiblemente PNG con fondo transparente</span></label><fieldset><legend>Idiomas asignados</legend><div id="publisherLanguageChecks" class="check-grid"></div></fieldset><div id="publisherTexts"></div><button class="primary" type="submit">Guardar editorial</button></form></div><div><div id="publisherList" class="list-stack"></div></div></div>
</section>

<section class="tab-panel" id="tab-people">
 <div class="section-head"><div><p class="eyebrow">CATÁLOGO</p><h1>Autores y series</h1></div></div>
 <div class="two-col"><div class="card"><h2>Autor / seudónimo</h2><form id="authorForm" enctype="multipart/form-data"><input type="hidden" name="id" id="authorId"><label>Nombre visible<input name="name" id="authorFormName" required></label><label>Web del autor<input name="website" id="authorWebsite" type="url" placeholder="https://..."></label><label>Imagen del autor<input name="photo" id="authorPhoto" type="file" accept="image/jpeg,image/png,image/webp"><span class="hint-inline">Se guarda en el servidor y se reutiliza automáticamente en las contraportadas impresas. El selector de archivo queda vacío al volver a editar por seguridad del navegador; la miniatura inferior confirma la imagen persistida.</span></label><div id="authorPhotoStatus" class="author-photo-status"><span class="hint">Sin imagen guardada.</span></div><div id="authorBiographyBlocks"></div><button class="primary" type="submit">Guardar autor</button></form><div class="list-filter"><input id="authorSearch" type="search" placeholder="Buscar autor, web o biografía"><span id="authorCount" class="hint"></span></div><div id="authorList" class="list-stack compact"></div></div>
 <div class="card"><h2>Serie</h2><form id="seriesForm"><input type="hidden" name="id" id="seriesId"><label>Nombre de la serie<input name="name" id="seriesName" required></label><label>Autor<select name="author_id" id="seriesAuthor" required></select></label><label>Web de la serie<input name="website" id="seriesWebsite" type="url" placeholder="https://..."></label><button class="primary" type="submit">Guardar serie</button></form><div class="list-filter"><input id="seriesSearch" type="search" placeholder="Buscar serie, autor o web"><span id="seriesCount" class="hint"></span></div><div id="seriesList" class="list-stack compact"></div></div></div>
</section>

<section class="tab-panel" id="tab-history">
 <div class="section-head"><div><p class="eyebrow">ARCHIVO DE PRODUCCIÓN</p><h1>EPUB generados</h1><p>Consulta, filtra y administra todas las generaciones. El estado de publicación se puede modificar sin volver a generar el EPUB.</p></div></div>
 <div class="card filter-card">
   <div class="filter-grid history-filter-grid">
     <label>Buscar<input id="historySearch" type="search" placeholder="Título, autor o editorial"></label>
     <label>Estado<select id="historyStatus"><option value="">Todos</option><option value="published">Publicado</option><option value="preorder">Preventa</option><option value="unpublished">No publicado</option></select></label>
     <label>Idioma<select id="historyLanguage"><option value="">Todos</option></select></label>
     <label>Editorial<select id="historyPublisher"><option value="">Todas</option></select></label>
     <label>Autor<select id="historyAuthor"><option value="">Todos</option></select></label>
     <label>Serie<select id="historySeries"><option value="">Todas</option></select></label>
     <label>Salida<select id="historyMode"><option value="">Todas</option><option value="kdp">KDP</option><option value="final">EPUB final</option></select></label>
     <label>Publicación desde<input id="historyDateFrom" type="date"></label>
     <label>Publicación hasta<input id="historyDateTo" type="date"></label>
   </div>
   <div class="filter-actions"><button class="secondary" id="clearHistoryFilters" type="button">Limpiar filtros</button><span id="historyCount" class="hint"></span></div>
 </div>
 <div class="card"><div class="table-wrap"><table><thead><tr><th>Generado</th><th>Libro</th><th>Idioma</th><th>Editorial</th><th>Salida</th><th>Publicación</th><th>Fecha publicación</th><th>Validación</th><th></th></tr></thead><tbody id="historyBody"></tbody></table></div></div>
</section>

<section class="tab-panel" id="tab-settings"><div class="section-head"><div><p class="eyebrow">SISTEMA</p><h1>Ajustes y copia de seguridad</h1></div></div><div class="two-col"><div class="card"><form id="settingsForm"><label>Año predeterminado<input type="number" name="default_year" id="defaultYear" min="1900" max="2200"></label><label class="check"><input type="checkbox" name="save_manuscript" id="defaultSaveManuscript"> Guardar manuscritos por defecto</label><button class="primary" type="submit">Guardar ajustes</button></form></div><div class="card"><h2>Biblioteca completa · ZIP</h2><p>Descarga el catálogo, manuscritos conservados, portadas, EPUB, interiores PDF e historial de publicaciones en un ZIP compatible con Atreyu EPUB Studio Desktop 2.2. La contraseña web no se incluye.</p><a class="primary button-link" href="api.php?action=export_library_zip">Descargar biblioteca completa (ZIP)</a><p class="hint">No edites la biblioteca durante la exportación. Si el servidor está configurado con biblioteca compartida, cierra la sesión web antes de abrirla en escritorio y espera a que Drive termine de sincronizar. En escritorio, abre Ajustes y copia de seguridad → Importar ZIP.</p><hr><h2>Exportar configuración</h2><p>Descarga editoriales, autores, series, proyectos, calendario de publicación y ajustes en JSON. Las contraseñas no se exportan.</p><a class="secondary button-link" href="api.php?action=export_data">Descargar configuración</a><hr><h2>Diagnóstico</h2><div id="diagnosticsBox" class="mono"></div></div></div></section>
</main>
<footer><span>Atreyu EPUB Studio · cPanel Edition</span><span>PHP + almacenamiento JSON · sin Docker ni instalaciones adicionales</span></footer>
</div>

<div id="publicationModal" class="modal" hidden>
 <div class="modal-backdrop" data-close-publication></div>
 <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="publicationModalTitle">
   <div class="modal-head"><div><p class="eyebrow">CALENDARIO EDITORIAL</p><h2 id="publicationModalTitle">Publicación</h2></div><button type="button" class="modal-close" data-close-publication aria-label="Cerrar">×</button></div>
   <form id="publicationForm"><input type="hidden" id="publicationBuildId" name="id"><div id="publicationBookMeta" class="publication-book-meta"></div><label class="switch-line"><input type="checkbox" id="publicationPublished" name="is_published"><span><strong>Publicado / disponible para venta</strong><small>Si la fecha está en el futuro, se mostrará automáticamente como Preventa.</small></span></label><label>Fecha de publicación o lanzamiento<input type="date" id="publicationDate" name="publication_date"></label><div id="publicationStatusPreview" class="publication-preview"></div><div class="modal-actions"><button type="button" class="secondary" data-close-publication>Cancelar</button><button type="submit" class="primary">Guardar publicación</button></div></form>
 </div>
</div>

<div id="printPublicationModal" class="modal" hidden>
 <div class="modal-backdrop" data-close-print-publication></div>
 <div class="modal-card print-publication-modal" role="dialog" aria-modal="true" aria-labelledby="printPublicationTitle">
  <div class="modal-head"><div><h2 id="printPublicationTitle">Publicación impresa</h2><div id="printPublicationMeta" class="hint"></div></div><button type="button" class="modal-close" data-close-print-publication aria-label="Cerrar">×</button></div>
  <form id="printPublicationForm">
   <input type="hidden" id="printPublicationId">
   <label>Estado editorial<select id="printPublicationStatus"><option value="unpublished">No publicado</option><option value="planned">Planificado</option><option value="review">En revisión KDP</option><option value="rejected">Requiere correcciones</option><option value="published">Publicado</option><option value="withdrawn">Retirado</option></select></label>
   <div class="form-pair"><label>Fecha prevista<input type="date" id="printPublicationPlanned"></label><label>Fecha real de publicación<input type="date" id="printPublicationActual"></label></div>
   <div class="form-pair"><label>ISBN (opcional)<input id="printPublicationIsbn" maxlength="22" placeholder="978…"></label><label>ASIN (opcional)<input id="printPublicationAsin" maxlength="10" placeholder="10 caracteres"></label></div>
   <label>Enlace a la ficha de venta (opcional)<input type="url" id="printPublicationUrl" placeholder="https://…" maxlength="2000"></label>
   <label>Observaciones<textarea id="printPublicationNotes" rows="3" maxlength="2000" placeholder="Revisión, incidencias, cambios de cubierta…"></textarea></label>
   <div class="modal-actions"><button type="button" class="secondary" data-close-print-publication>Cancelar</button><button type="submit" class="primary" id="savePrintPublicationBtn">Guardar publicación</button></div>
  </form>
  <section class="print-publication-history"><h3>Historial de cambios</h3><div id="printPublicationHistory"></div></section>
 </div>
</div>
<script src="app.js?v=1.6.7"></script><script src="creative-core.js?v=3.0.0-rc3"></script><script src="creative-ui.js?v=3.0.0-rc3"></script><script src="print-tools.js?v=3.0.0-rc3"></script></body></html>
