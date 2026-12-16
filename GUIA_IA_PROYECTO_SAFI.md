# Guía del Proyecto SAFI para Agentes de IA

> Última actualización: 2026-12-07  
> Ubicación del repositorio analizado: `C:\xampp\htdocs\SAFI`

## 1) Objetivo de este documento

Este archivo resume el proyecto SAFI para que un agente de IA pueda:

- Entender rápidamente la arquitectura real del sistema.
- Ubicar los puntos de entrada y archivos críticos.
- Aplicar mejoras sin romper flujos operativos existentes.
- Priorizar optimizaciones técnicas y de seguridad con bajo riesgo.

---

## 2) Resumen funcional del sistema

SAFI es un monolito PHP legacy orientado a operación de flotas y negocio automotriz. Cubre, entre otros:

- Ventas de vehículos.
- Servicios/taller (órdenes, repuestos, seguimiento).
- Inspecciones vehiculares.
- Averías/reclamos.
- Citas.
- Traslados.
- Integraciones de correo y SAP.

Arquitectónicamente, mezcla backend PHP procedural + HTML + JavaScript en los mismos archivos.

---

## 3) Stack y ejecución

- Runtime: PHP (sin framework moderno).
- Servidor local esperado: XAMPP/Apache.
- Base de datos: MySQL/MariaDB (vía `mysqli`).
- Frontend: jQuery + Bootstrap + librerías vendorizadas en `www/plugins`.
- Dependencias Composer:
  - En raíz: `phpoffice/phpword`.
  - En `www/`: `aws/aws-sdk-php`, `dompdf/dompdf`.

No existe pipeline moderno de build/lint/test automatizado para toda la aplicación.

---

## 4) Estructura del repositorio

Estructura resumida (alto nivel):

```text
SAFI/
├── backup/                 # Respaldos manuales por fecha/incidente
├── plantillas/             # Plantillas DOCX (contratos)
├── reportes/               # Activos de reportes
├── sql/                    # Scripts SQL de cambios
├── www/                    # DocumentRoot y núcleo de la app
│   ├── include/            # Framework, config, helpers, correo, IA
│   ├── js/                 # JS compartido
│   ├── css/                # CSS compartido
│   ├── plugins/            # Librerías frontend vendorizadas
│   ├── citas/              # Submódulo de citas (estructura propia)
│   ├── SAP/                # Integración/sincronización SAP
│   ├── traslados/          # Submódulo de traslados (estructura propia)
│   ├── sql/                # SQL específico de www
│   ├── logs/               # Logs runtime
│   ├── s3_bucket/          # Recursos/flujo asociado a S3
│   └── *.php               # Programas/módulos principales
├── composer.json           # Composer raíz
├── CONTEXTO_MEJORAS_SAFI.md
└── BITACORA_CAMBIOS_SAFI.md
```

---

## 5) Archivos núcleo (lectura obligatoria para cualquier agente)

1. `www/include/framework.php`
   - Núcleo compartido: sesión, cookies, permisos, utilidades y funciones DB.
   - Define convenciones globales que afectan casi todos los módulos.

2. `www/index.php`
   - Login/logout, creación de sesión, validaciones de acceso.

3. `www/main.php`
   - Shell principal autenticado, menú dinámico por permisos.

4. `www/include/config.php`
   - Configuración sensible (DB, correo y otras constantes).
   - Tratar con extremo cuidado.

5. Módulos operativos por prefijo (`www/*.php`)
   - `servicio_*`, `inspeccion_*`, `averia_*`, `ventas_*`, `cotizacion_*`, `traslado_*`, etc.

---

## 6) Convenciones de implementación existentes

### 6.1 Enrutamiento por acción (`a`)

Patrón recurrente en archivos `*_mant.php` y similares:

- Se evalúa `$_REQUEST['a']`.
- Se ejecuta acción (guardar, eliminar, consultar, etc.).
- Se responde JSON o se renderiza HTML en el mismo archivo.

### 6.2 Seguridad y permisos

- Sesión basada en `$_SESSION`.
- Validación de cookies de seguridad (`urs`, `sgt`).
- Permisos por IDs numéricos (por ejemplo `tiene_permiso(...)`).

### 6.3 Acceso a datos

- Uso intensivo de helpers globales SQL.
- En varias áreas aún hay SQL construido por string.

### 6.4 UI acoplada al backend

- HTML + PHP + JS mezclados.
- Carga de vistas/módulos con AJAX en algunos flujos.

---

## 7) Flujos críticos del negocio/técnicos

1. **Autenticación y sesión**
   - Login en `www/index.php`.
   - Control de sesión/expiración en `www/include/framework.php`.

2. **Mantenimiento de entidades principales**
   - Archivos `*_mant.php` por dominio.

3. **Gestión de archivos/fotos**
   - Subidas locales y/o manejo asociado a S3 según módulo.

4. **Documentos de ventas/contratos**
   - Plantillas DOCX en `plantillas/` y generación en módulos de ventas.

5. **Integraciones externas**
   - Correo (múltiples `correo_*.php`).
   - SAP (`www/SAP/`).
   - IA para comprobantes (`www/include/ia_comprobantes.php`).

---

## 8) Riesgos técnicos actuales a considerar por cualquier IA

- Monolito procedural con alto acoplamiento por includes/globales.
- Posible exposición de configuración sensible en archivos locales.
- Superficie de errores amplia por mezcla de lógica de negocio + UI.
- Ausencia de suite de pruebas automatizadas completa.
- Presencia de archivos legacy/duplicados y backups dentro del repo.
- `.gitignore` con indicios de conflicto de merge no resuelto.

---

## 9) Guía operativa para un agente de IA (recomendado)

### 9.1 Antes de cambiar código

1. Identificar módulo y archivo exacto.
2. Confirmar permisos y rutas afectadas.
3. Trazar tablas SQL tocadas por la acción.
4. Verificar si existe archivo duplicado que deba mantenerse consistente.

### 9.2 Durante cambios

1. Aplicar cambios mínimos y focalizados.
2. No mezclar refactors amplios con fixes puntuales.
3. Mantener compatibilidad con el patrón actual de respuesta/acciones.

### 9.3 Validación mínima

Como baseline, ejecutar sintaxis al menos en archivos modificados:

```bash
php -l ruta/al/archivo.php
```

Para cambios funcionales sensibles, validar flujo real en entorno local (login, permisos, guardado/consulta).

---

## 10) Oportunidades de mejora y optimización (priorizadas)

### Prioridad alta

1. Endurecer manejo de secretos y configuración.
2. Reducir SQL dinámico en rutas críticas.
3. Unificar lógica duplicada en módulos equivalentes.
4. Normalizar respuestas JSON y manejo de errores.

### Prioridad media

1. Introducir capa de servicios/helpers por dominio.
2. Agregar pruebas smoke para flujos críticos.
3. Estandarizar logs por módulo y severidad.

### Prioridad baja (evolución)

1. Separar progresivamente backend y frontend.
2. Preparar migración por fases a arquitectura más modular.

---

## 11) Reglas prácticas para evitar regresiones

- Evitar cambios simultáneos en muchos dominios.
- No tocar autenticación/sesión sin prueba manual completa.
- Si se cambia una consulta central, validar impacto en reportes y listados.
- Preservar compatibilidad de parámetros `$_REQUEST` existentes.
- Documentar cada cambio sustancial en bitácora técnica.

---

## 12) Archivos de contexto ya existentes

Este documento complementa y no reemplaza:

- `CONTEXTO_MEJORAS_SAFI.md`
- `BITACORA_CAMBIOS_SAFI.md`
- `www/BITACORA_CAMBIOS.md`

Se recomienda mantener los tres sincronizados en cada mejora relevante.

