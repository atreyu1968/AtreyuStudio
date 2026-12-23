# Atreyu EPUB Studio 3.0 — Creative & Editorial Suite (RC2)
Candidato de desarrollo, no versión estable. Bases reales recuperadas: escritorio 2.2.1 y cPanel 1.6.3 con parches 1.6.4, 1.6.5 y 1.6.7.

## Compilación y actualización
- `python3 scripts/assemble.py dist`: reconstruye los recursos editoriales originales y prepara web y escritorio.
- En Windows x64, con PHP 8.4 x64, nuget y .NET Framework, `pwsh scripts/build-windows.ps1`. Compila launcher e instalador con verificación de extracción. El instalador conserva la biblioteca y versión anterior. EXE sin firma digital.
- GitHub Actions valida PHP/JS, integración HTTP, prueba navegador, actualización offline y compila paquetes. Descarga los artefactos de la ejecución que corresponda a tu commit.
- Para cPanel con shell y Python 3.11+: extrae el artefacto web y conserva el ZIP interior. Cierra sesiones y desactiva el uso compartido; revisa copias y permisos. Ejecuta `python3 scripts/update-web.py paquete.zip /ruta/sitio /ruta/privada/copias --sha256 HASH_VERIFICADO` para comprobar; añade `--apply` sólo tras verificar el hash obtenido separadamente de GitHub. Preserva storage, montaje Drive, configuración personalizada y credenciales. No sustituir .htaccess ni configuración de seguridad personalizados sin revisión. Requiere PHP 8 con zip, mbstring y cURL para API.
- Las bibliotecas se guardan en la ruta previa y las nuevas novelas en una clave aditiva creative_projects del catálogo JSON. Evita abrir versiones diferentes sobre la misma biblioteca y no edites simultáneamente desde Drive. No se incluye ninguna biblioteca, clave ni original privado.

## Funcionalidad RC2
37 prompts, ficha narrativa, escritura de capítulos secuenciales, bloques API con extracción de citas, evidencia literal, contexto inmediato y recuperación léxica ponderada y búsqueda semántica local opcional mediante embeddings de Ollama (requiere modelo local instalado), registro de memoria, versiones de capítulos, aprobación humana, banco de benchmark manual, consola API con nueve proveedores, presupuesto máximo de 5 EUR y objetivo 3 EUR, integración con los generadores EPUB/PDF existentes. La API ofrece una reserva según tarifas máximas manualmente confirmadas; no garantiza facturación exacta ni presupuestos del proveedor. Las claves no se persisten, pueden proceder de variables ATREYU_API_PROVEEDOR. En web, los proveedores locales sólo están permitidos si ATREYU_ENABLE_LOCAL_AI=1. No se efectúan llamadas API de pago en las pruebas.

### Cambios RC2
- Contexto acotado: registro completo persistido; ordena por relevancia y conserva citas, capítulo de origen y cobertura explícita. Los dos últimos capítulos y canon siguen siendo imprescindibles; si no caben, se bloquea, nunca se truncan silenciosamente.
- Cambios de canon o capítulo invalidan los dependientes y sus hechos. Requiere revisión en orden, conserva textos y versiones; no permite aprobar hasta revisar todas las memorias. Las evidencias invalidadas deben registrarse de nuevo.
- Presupuesto remoto máximo 5 EUR incluso si un catálogo anterior tiene un límite superior. Las reservas inciertas siguen bloqueando; los costes del proveedor pueden exceder estimaciones por tarifas, impuestos o usos no previstos.
- Candidatos ciegos: GET creativo no envía modelo, orden por código aleatorio, huella del prompt, revelación expresa después de evaluar todos. Quien importa candidatos conoce su identidad; no es un sistema de roles separados. ZIP de biblioteca contiene los datos completos, no distribuir a evaluadores.
- Actualización web exige SHA-256 en modo aplicar, valida rutas y estructura, copia privada, preservación de datos y restauración en errores.

## Validación y limitaciones
RC1 compiló Windows, superó extracción, pruebas HTTP y navegador. RC2 añade pruebas de escala artificial (más de 100.000 palabras), revisión de dependencias, presupuesto, anonimización y actualización offline. Consulta Actions para los resultados efectivos por commit. Pendientes: evaluación literaria real y coste real de novela, motor semántico con modelo Ollama real, benchmark automático de APIs, Drive multiequipo y auditoría de seguridad, instalación real con WebView2 en Windows y actualización real de cPanel. No se garantiza el cumplimiento de KDP sin preflight de cada publicación.
