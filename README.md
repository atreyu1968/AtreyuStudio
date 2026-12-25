# Atreyu EPUB Studio 3.0 — Creative & Editorial Suite (RC5)
Candidato de desarrollo, no versión estable. Bases reales recuperadas: escritorio 2.2.1 y cPanel 1.6.3 con parches 1.6.4, 1.6.5 y 1.6.7.

## Compilación y actualización
- `python3 scripts/assemble.py dist`: reconstruye los recursos editoriales originales y prepara web y escritorio.
- En Windows x64, con PHP 8.4 x64, nuget y .NET Framework, `pwsh scripts/build-windows.ps1`. Compila launcher e instalador con verificación de extracción. El instalador conserva la biblioteca y versión anterior. EXE sin firma digital.
- GitHub Actions valida PHP/JS, integración HTTP, prueba navegador, actualización offline y compila paquetes. Descarga los artefactos de la ejecución que corresponda a tu commit.
- Para cPanel con shell y Python 3.11+: extrae el artefacto web y conserva el ZIP interior. Cierra sesiones y desactiva el uso compartido; revisa copias y permisos. Ejecuta `python3 scripts/update-web.py paquete.zip /ruta/sitio /ruta/privada/copias --sha256 HASH_VERIFICADO` para comprobar; añade `--apply` sólo tras verificar el hash obtenido separadamente de GitHub. Preserva storage, montaje Drive, configuración personalizada y credenciales. No sustituir .htaccess ni configuración de seguridad personalizados sin revisión. Requiere PHP 8 con zip, mbstring y cURL para API.
- Las bibliotecas se guardan en la ruta previa y las nuevas novelas en una clave aditiva creative_projects del catálogo JSON. Evita abrir versiones diferentes sobre la misma biblioteca y no edites simultáneamente desde Drive. No se incluye ninguna biblioteca, clave ni original privado.

## Funcionalidad RC5
37 prompts, ficha narrativa, escritura de capítulos secuenciales, bloques API con extracción de citas, evidencia literal, contexto inmediato y recuperación léxica ponderada y búsqueda semántica local opcional mediante embeddings de Ollama (requiere modelo local instalado), registro de memoria, versiones de capítulos, aprobación humana, banco de benchmark manual, consola API con nueve proveedores, presupuesto máximo de 5 EUR y objetivo 3 EUR, integración con los generadores EPUB/PDF existentes. La API ofrece una reserva según tarifas máximas manualmente confirmadas; no garantiza facturación exacta ni presupuestos del proveedor. Las claves no se persisten, pueden proceder de variables ATREYU_API_PROVEEDOR. En web, los proveedores locales sólo están permitidos si ATREYU_ENABLE_LOCAL_AI=1. No se efectúan llamadas API de pago en las pruebas.

### Cambios RC2
- Contexto acotado: registro completo persistido; ordena por relevancia y conserva citas, capítulo de origen y cobertura explícita. Los dos últimos capítulos y canon siguen siendo imprescindibles; si no caben, se bloquea, nunca se truncan silenciosamente.
- Cambios de canon o capítulo invalidan los dependientes y sus hechos. Requiere revisión en orden, conserva textos y versiones; no permite aprobar hasta revisar todas las memorias. Las evidencias invalidadas deben registrarse de nuevo.
- Presupuesto remoto máximo 5 EUR incluso si un catálogo anterior tiene un límite superior. Las reservas inciertas siguen bloqueando; los costes del proveedor pueden exceder estimaciones por tarifas, impuestos o usos no previstos.
- Candidatos ciegos: GET creativo no envía modelo, orden por código aleatorio, huella del prompt, revelación expresa después de evaluar todos. Quien importa candidatos conoce su identidad; no es un sistema de roles separados. ZIP de biblioteca contiene los datos completos, no distribuir a evaluadores.
- Actualización web exige SHA-256 en modo aplicar, valida rutas y estructura, copia privada, preservación de datos y restauración en errores.

## Validación y limitaciones
RC1 compiló Windows, superó extracción, pruebas HTTP y navegador. RC2 añade pruebas de escala artificial (más de 100.000 palabras), revisión de dependencias, presupuesto, anonimización y actualización offline. Consulta Actions para los resultados efectivos por commit. Pendientes: evaluación literaria real y coste real de novela, motor semántico con modelo Ollama real, benchmark automático de APIs, Drive multiequipo y auditoría de seguridad, instalación real con WebView2 en Windows y actualización real de cPanel. No se garantiza el cumplimiento de KDP sin preflight de cada publicación.

## RC3 — laboratorio y control editorial
- Laboratorio local en Evaluación ciega: corpus ficticio de 29 capítulos, cinco preguntas con respuesta y origen conocidos. Contexto reciente, íntegro, memoria registrada, selección léxica de prueba y embeddings locales. El previsualizador mide presencia de citas, no calidad de respuestas. La llamada de benchmark acepta únicamente Ollama/LM Studio en loopback, requiere confirmación, no envía manuscritos del autor y conserva los resultados por proyecto (aciertos exactos, tiempo, tokens si el proveedor los comunica, huella y evidencia). La recuperación léxica del laboratorio es una implementación de referencia, no exactamente la recuperación JS de escritura. Para semantic necesita un modelo de embeddings instalado en Ollama; web exige ATREYU_ENABLE_LOCAL_AI=1.
- Las pruebas HTTP de proveedores usan un doble local explícito y no miden calidad de IA. La ejecución con un modelo instalado es una prueba separada.
- La migración aditiva conserva el catálogo anterior exacto en storage/backups/migrations (privado; no incluido en ZIP de intercambio). Se rechazan catálogos con esquema creativo superior o mal formado. Las pruebas utilizan catálogos ficticios de forma compatible con versiones anteriores, no bibliotecas reales de usuario. Se serializan las solicitudes de API también cuando una lectura puede activar una migración.
- EPUB: comprobación estructural adicional real con PHP DOM y ZIP (mimetype, manifiesto, spine, XHTML, portada y enlaces internos). No equivale al validador oficial EPUBCheck/KDP. PHP requiere DOM además de zip, mbstring y cURL.
- Impresión: descarga de composición local de portada JPG y cubiertas PDF con la portada frontal aportada, fondo oscuro, sinopsis, sello textual y zona de código de barras. Es un borrador dimensional RGB, no una cubierta validada por KDP; compara siempre con la plantilla oficial, especialmente tapa dura. El dossier Markdown reúne datos del paquete y deja sin inventar ISBN/ASIN, precio y categorías.
- Pruebas independientes de los EPUB (ZIP/XML) y PDF (Poppler, páginas reales, tamaño, fuentes, texto español y separación silábica); pruebas de exportación de cubiertas con navegador real. Consulta Actions para los resultados efectivos por commit.

- En bibliotecas compartidas se detectan copias en conflicto y desaparición del catálogo también durante una sesión, y se bloquea escritura si cambia el aviso de uso. La prueba usa un directorio local con conflictos de sincronización simulados; no demuestra exclusión distribuida entre dispositivos Drive.

## RC4 — canal de actualización pública
- La versión 2.2.x consulta exclusivamente /releases/latest y requiere una etiqueta estable, un EXE con nombre exacto y el digest SHA-256 devuelto por GitHub. Los artefactos de Actions no satisfacen ese contrato.
- El puente estable 2.2.3 es una utilidad independiente para el actualizador anterior: no sustituye la instalación de Atreyu. Una vez descargado desde 2.2.x y ejecutado, busca una candidata 3.0, solicita autorización, verifica su descarga y permite abrir el instalador normal. La propia candidata RC4 también reconoce el canal de candidatas en una consulta manual; no las anuncia automáticamente como versiones estables.
- Las publicaciones se crean sólo tras las comprobaciones del flujo completo y un commit explícito [publish-updates]. El instalador de la candidata y el puente se publican por separado y se verifica su digest antes de hacerlos públicos. Una prueba Windows posterior utiliza el código original de actualización 2.2 (sólo renombrada la clase), descarga realmente el puente y prueba la descarga de la RC sin instalarla. No se sobrescriben publicaciones existentes.
- El puente y el instalador no tienen firma Authenticode. El SHA-256 verifica integridad del archivo publicado, no sustituye la firma del editor ni la evaluación de seguridad de Windows. La instalación efectiva requiere confirmación del usuario y copia de seguridad de la biblioteca antes de migrar.

## RC5 — reparación del instalador Windows

- Espera hasta 30 segundos si la instalación anterior sigue bloqueada, informa de procesos Atreyu/PHP detectados en esa carpeta y permite reintentar sin cerrar procesos a la fuerza.
- Libera el directorio de trabajo heredado al iniciar desde una versión anterior. Descarga y ejecuta el instalador fuera de la carpeta del programa.
- Mantiene la instalación anterior como copia y revierte si no puede activar la nueva. La biblioteca y su ubicación no se cambian.
- Pruebas automatizadas con bloqueo real de directorio Windows, bloqueo persistente, liberación retardada y nueva instalación.

## Exportar una edición Kindle guardada

En **Historial**, elige la fila KDP correcta y pulsa **EPUB con portada / AZW3**. También aparece al finalizar la generación. Elige la portada frontal del paquete de impresión de esa edición (en su defecto, la del proyecto) o selecciona una imagen. Las portadas guardadas deben ser JPG o PNG. Para WebP usa **Elegir otra imagen**, que convierte a PNG en el navegador. El límite es de 20 MB tras la conversión y 50 megapíxeles, sujeto a los límites de PHP. Para AZW3 puedes omitir la portada personalizada o convertir directamente una edición final.

La descarga usa el EPUB de Atreyu de esa fila. No requiere el Markdown, no modifica la publicación ni crea otra fila. Conserva la descarga por separado. El EPUB final requiere ZIP y DOM. AZW3 utiliza además Calibre en el equipo que ejecuta PHP.

- En Windows instala Calibre en su ubicación habitual y reinicia Atreyu.
- En web instala Calibre en el servidor y permite proc_open, proc_get_status, proc_terminate y proc_close para la aplicación. Si cPanel no lo admite, solo estará disponible la descarga EPUB. No se envían libros a servicios externos.
- Para otras ubicaciones configura ATREYU_EBOOK_CONVERT con la ruta absoluta del ejecutable ebook-convert y reinicia el proceso de la aplicación. El usuario del servicio necesita acceso de ejecución y un directorio temporal escribible. El límite de conversión es de 120 segundos, sujeto a los tiempos del servidor.
