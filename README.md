# Atreyu EPUB Studio 3.0 — Creative & Editorial Suite (RC1)
**Candidato de desarrollo**, no versión estable. Bases reales recuperadas: escritorio 2.2.1 y cPanel 1.6.3 con parches 1.6.4, 1.6.5 y 1.6.7.

## Compilación
- `python3 scripts/assemble.py dist`: reconstruye los recursos editoriales originales y prepara web y escritorio.
- En Windows x64, con PHP 8.4 x64, nuget y .NET Framework, `pwsh scripts/build-windows.ps1`. Compila launcher e instalador con verificación de extracción. El instalador conserva la biblioteca y versión anterior.
- El flujo GitHub Actions intenta validar PHP/JS y compilar los paquetes, cuyos artefactos se descargan desde Actions si la ejecución termina correctamente. No se publica automáticamente una Release estable.
- Para cPanel, copia solo los archivos de programa de dist/web, conserva storage, configuración local y credenciales, y haz copia antes. Se requiere PHP 8 con zip, mbstring y cURL para API. No sustituir .htaccess ni configuración de seguridad personalizados sin revisión.
- Las bibliotecas se guardan en la ruta previa y las nuevas novelas en una clave aditiva creative_projects del catálogo JSON. Evita abrir versiones diferentes sobre la misma biblioteca y no edites simultáneamente desde Drive. No se incluye ninguna biblioteca, clave ni original privado.

## Funcionalidad RC
37 prompts, ficha narrativa, escritura de capítulos secuenciales, bloques API con extracción de citas, evidencia literal, contexto inmediato y recuperación léxica ponderada y búsqueda semántica local opcional mediante embeddings de Ollama (requiere modelo local instalado), registro de memoria, versiones de capítulos, aprobación humana, banco de benchmark manual, consola API con nueve proveedores, presupuesto 5 EUR y objetivo 3 EUR, integración con los generadores EPUB/PDF existentes. La API ofrece una reserva conservadora según tarifas manualmente confirmadas; no garantiza facturación exacta ni presupuestos del proveedor. Las claves no se persisten, pueden proceder de variables ATREYU_API_PROVEEDOR. En web, los proveedores locales sólo están permitidos si ATREYU_ENABLE_LOCAL_AI=1. No se efectúan llamadas API de pago en las pruebas.

## Estado de validación
Prueba Node del núcleo ejecutada: recuperación capítulo 1→30, citas, secuencia, capítulos, rúbrica y 37 prompts. La interfaz en Chromium, PHP, los servicios externos, la instalación y las migraciones reales requieren validación. La prueba UI simulada no pudo arrancar aquí por falta del binario Chromium. No hay costes ni notas de modelo verificados. Quedan pendientes la validación del motor semántico con Ollama real, evaluación completa y automática del benchmark, pruebas reales de Drive y auditoría de seguridad. La restauración web local es experimental y no se permite sobre el montaje compartido.
