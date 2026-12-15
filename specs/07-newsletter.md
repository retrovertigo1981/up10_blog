# Spec 07 — Newsletter automática

> **Estado:** aprobado para implementación (13/12/2026)
> **Motor de envío:** Brevo
> **Remitente:** `newsletter@mail.up10.cl`
> **Cadencia:** cada 10 días, 09:00 America/Santiago
> **Contenido:** 10 notas, seleccionadas automáticamente
> **Implementación:** `apps/cms/plugin/up10-core/includes/newsletter.php`

---

## 1. Decisiones

| Parámetro | Valor |
|---|---|
| ESP | Brevo |
| Dominio de envío | `mail.up10.cl` (subdominio autenticado) |
| Remitente | `newsletter@mail.up10.cl` |
| Responder a | `prensa@up10.cl` |
| Cadencia | 10 días |
| Hora | 09:00 de Santiago |
| Notas por edición | 10 (1 hero + 9) |
| Ventana | Desde el último envío (~10 días) |
| Intervención humana | Ninguna: selección, render y envío automáticos |
| Bloques externos | Ninguno. Sin YouTube, TOP 10, Instagram ni eventos |

El brief no menciona la newsletter; la conversación con el cliente la confirmó. YouTube y sus pestañas son un trabajo aparte y no alimentan esta spec.

### 1.1 Dominio de envío

Brevo exige un TXT de propiedad (`brevo-code`) en la raíz del dominio. En `up10.cl` ya existe el TXT del SPF de Hostinger y el verificador de Brevo falla cuando ambos conviven. Por eso la newsletter se autentica y envía desde `mail.up10.cl`:

- `up10.cl` conserva SPF, MX y DKIM de Hostinger.
- `mail.up10.cl` tiene su propio Brevo code, DKIM y DMARC.
- El remitente es `newsletter@mail.up10.cl`; el Reply-To sigue en `prensa@up10.cl`.
- El cliente autorizó el uso del subdominio.

---

## 2. Principios

1. **WordPress manda.** El consentimiento y la selección viven en WordPress; Brevo solo entrega.
2. **Reproducible.** Cada edición guarda un snapshot de lo enviado: título, bajada, imagen, URL, categoría y motivo.
3. **Determinista.** El mismo conjunto de candidatos produce la misma edición.
4. **Auditable.** Cada ítem registra por qué entró (`exclusivo`, `ultima-hora`, `destacado`, `reciente`, `forzada`, `backfill`).
5. **Seguro por defecto.** Sin notas suficientes o sin Brevo configurado, no se envía nada.

---

## 3. Modelo

### 3.1 CPT `newsletter_issue`

Privado, visible en el admin (`show_ui`), sin frontend ni REST propio de WordPress.

| Meta | Tipo | Uso |
|---|---|---|
| `_up10_issue_number` | int | Número correlativo |
| `_up10_period_start` | timestamp | Inicio de ventana |
| `_up10_period_end` | timestamp | Fin de ventana |
| `_up10_scheduled_for` | timestamp | Envío programado que originó la edición |
| `_up10_status` | string | `ready`, `sending`, `sent`, `failed` |
| `_up10_subject` | string | Asunto |
| `_up10_preheader` | string | Texto de vista previa |
| `_up10_hero_post` | int | ID de la nota principal |
| `_up10_algorithm` | string | Versión del algoritmo (`v1`) |
| `_up10_brevo_campaign_id` | int | Campaña en Brevo |
| `_up10_sent_at` | timestamp | Envío efectivo |
| `_up10_recipients` | int | Reservado para el conteo de Brevo |
| `_up10_last_error` | string | Último código de error |

### 3.2 Tabla `up10_newsletter_items`

| Columna | Tipo | Uso |
|---|---|---|
| `id` | bigint | PK |
| `issue_id` | bigint | Edición |
| `post_id` | bigint | Nota original |
| `position` | tinyint | 1–10 |
| `reason` | varchar(32) | Motivo de selección |
| `snapshot` | longtext | JSON congelado del ítem |

Índices: único `(issue_id, post_id)`, `(issue_id, position)`, `(post_id)`.

El snapshot contiene `id`, `slug`, `title`, `dek`, `url`, `cover`, `email_hero`, `email_card`, `category`, `tipo`, `publishedAt` y `reason`. Si una nota se edita o se borra después, la edición enviada sigue siendo íntegra.

---

## 4. Ajustes

Todos en **Ajustes UP10 → Newsletter**.

| Campo | Default | Regla |
|---|---|---|
| `newsletter_enabled` | off | Kill switch general |
| `newsletter_auto_send` | on | Si se apaga, genera y espera envío manual por CLI |
| `newsletter_cadence_days` | 10 | Días entre ediciones |
| `newsletter_send_time` | 09:00:00 | Hora de Santiago |
| `newsletter_first_send_at` | vacío | Si está vacío, primera edición a N días |
| `newsletter_issue_size` | 10 | Notas por edición |
| `newsletter_max_per_category` | 3 | Cupo por categoría |
| `newsletter_repeat_window` | 2 | Ediciones sin repetir una nota |
| `newsletter_min_items` | 8 | Bajo este mínimo no se envía |
| `newsletter_sender_email` | `newsletter@mail.up10.cl` | Remitente |
| `newsletter_sender_name` | `UP10` | Nombre visible |
| `newsletter_reply_to` | `prensa@up10.cl` | Responder a |
| `newsletter_brevo_list_id` | 0 | Alternativa a la constante |
| `newsletter_test_email` | vacío | Destino de pruebas |

En cada artículo se agrega **Newsletter → Inclusión** (`newsletter_mode`):

- `auto`: la decide el algoritmo.
- `force`: entra sí o sí en la próxima edición, aunque su categoría esté llena.
- `exclude`: no entra.

### Constantes (`wp-config.php`)

```php
define( 'UP10_BREVO_API_KEY', '...' );
define( 'UP10_BREVO_LIST_ID', 3 );
define( 'UP10_BREVO_WEBHOOK_TOKEN', '...' );
define( 'UP10_PUBLIC_URL', 'https://up10.cl' ); // opcional
```

Ningún secreto se guarda en el repositorio ni en la base de datos.

---

## 5. Selección

```
ventana = (último envío, ahora]        // ~10 días
pool    = notas publicadas en la ventana, con imagen destacada,
          sin `newsletter_mode = exclude` y sin repetir las últimas
          `repeat_window` ediciones

1. Hero (1)
   - señal `exclusivo`
   - señal `ultima-hora`
   - `is_featured`
   - la más reciente

2. Relleno (hasta 10)
   - primero las forzadas, sin cupo
   - luego por fecha descendente, máximo 3 por categoría

3. Backfill
   - si aún faltan, completar por fecha ignorando cupos

4. Corte
   - si el total < min_items (8), no se envía y se reintenta en 6 h
```

Reglas:

- **Desempate:** fecha descendente y, si empatan, ID descendente.
- **Sin repetición estructural:** la ventana no se solapa entre ediciones.
- **Sin imagen, no entra:** `up10_serialize_post_summary()` devuelve `null`.
- **Motivos:** `exclusivo`, `ultima-hora`, `destacado`, `mas-reciente`, `reciente`, `forzada`, `backfill`.
- **Backfill** puede romper el cupo de categoría, nunca el mínimo.

---

## 6. Programación

- `up10_newsletter_next_send_at()` guarda el próximo envío en la opción `up10_newsletter_next_send_at`.
- Sin fecha previa: usa `newsletter_first_send_at` o `ahora + cadencia` a la hora configurada.
- Tras un envío: `next_send_at = sent_at + cadencia` (misma hora).
- Runner `up10_newsletter_run` en el hook `up10_newsletter_run`, cada 5 minutos.
- Cron real de hPanel ejecuta `wp-cron.php` cada 5 minutos; sin él nada de esto es confiable.
- **Lock:** transient `up10_newsletter_lock` por 15 minutos.
- **Reintentos:** un fallo deja la edición en `failed` y no avanza la fecha; el siguiente ciclo reintenta.
- **Reconciliación:** si Brevo ya la envió, se marca `sent` sin reenviar.
- **Edición pendiente:** se identifica por `_up10_scheduled_for` + estado `ready|failed|sending`.
- **Skip:** si no hay notas suficientes, `up10_newsletter_skip_until` evita reintentos cada 5 minutos.

---

## 7. Render

### Asunto

Alterna por número de edición:

- Impar: `Las 10 de UP10 · 03.12–13.12`
- Par: `{titular del hero} y 9 más` (titular recortado a 70 caracteres)

### Preheader

Bajada del hero, recortada a 140 caracteres.

### Cuerpo

Layout editorial de una columna basado en la anatomía de referencia (tablas, sin CSS Grid/Flex):

- Contenedor 600 px, fondo crema `#fae3b9`, tarjetas `#fffaf0` con borde `#f0d9a8`.
- Logo wordmark PNG centrado (`assets/email/logo-wordmark.png`, 220 px).
- Bajada dinámica con la cantidad real de notas.
- **Featured:** 1 nota con imagen grande, categoría, titular, bajada y CTA.
- **Supporting:** 8 tarjetas horizontales alternadas (imagen izquierda/derecha) con imagen optimizada, categoría, titular, bajada corta y enlace.
- **Cierre:** la 10ª nota como tarjeta solo texto con CTA.
- **Pie:** “Síguenos”, redes configuradas en Ajustes UP10, correo, privacidad, “Ver en el navegador” y baja (`{{ unsubscribe }}` en campaña).
- **Fuentes de marca garantizadas:** los titulares + categoría, los botones, “Leer nota” y “Síguenos” se rasterizan como PNG 2x con GD/FreeType usando `IntegralCF-Bold.otf` y `Anton-Regular.ttf`. Se cachean en `wp-content/uploads/up10-newsletter-images/` y llevan `alt` real. Así se ven con las fuentes de marca en Gmail, Outlook y cualquier cliente, no solo en Apple Mail.
  - Si el servidor no tiene GD/FreeType (`imagettftext`), el renderer cae al texto vivo con `@font-face` y fallback; la pantalla de Vista previa lo advierte.
  - Al bloquear imágenes, los clientes muestran el `alt` (titular/categoría).
- **Texto de lectura:** las bajadas, el intro y el pie funcional quedan como texto real en Gelasio con Georgia de respaldo (métricas idénticas) para no convertir todo el correo en imagen. Gmail/Outlook muestran Georgia; Apple Mail/iOS cargan Gelasio.
- **Web fonts:** `@font-face` dentro de `@media screen` para los textos vivos, servidas desde `assets/email/fonts/` con CORS y MIME `font/woff2`. Outlook clásico ignora `@font-face` y usa el stack sin comillas.
- **Responsive:** media query apila imagen y texto en móvil; Outlook conserva el layout de tablas.
- **Responsive:** media query apila imagen y texto en móvil; Outlook conserva el layout de tablas.
- Las imágenes usan `large` para el hero y `medium_large` para las tarjetas; se guardan en el snapshot.

### Versión web

- Ruta pública `https://up10.cl/newsletter/{number}` (React): muestra el HTML de la edición enviada en un iframe del mismo renderer (`campaign=false`), con altura automática.
- El correo incluye el enlace “Ver en el navegador”.
- `GET /wp-json/up10/v1/newsletter/issues/{number}` devuelve `{ data: ... }` con la edición y su HTML, solo si ya fue enviada.
- `Newsletters → Vista previa` en el admin muestra el HTML real de la próxima edición en un iframe, con modo **Próxima edición real** o **Simular con las últimas 10 notas publicadas** (ventana de 365 días). No guarda ni envía.

---

## 8. Envío con Brevo

### Campaña

```
POST /v3/emailCampaigns
{
  "name": "UP10 Newsletter #12",
  "subject": "...",
  "sender": { "name": "UP10", "email": "newsletter@mail.up10.cl" },
  "replyTo": "prensa@up10.cl",
  "previewText": "Bajada del hero...",
  "htmlContent": "...",
  "recipients": { "listIds": [3] }
}
```

`replyTo` va como **string**, no como objeto: la API de campañas lo rechaza con “ReplyTo email should be valid” si se envía `{ "email": ... }`. `previewText` es el preheader de la edición.

Luego `POST /v3/emailCampaigns/{id}/sendNow`.

### Idempotencia

- El `campaign_id` se guarda antes de enviar.
- En un reintento se consulta `GET /v3/emailCampaigns/{id}`:
  - `sent` → se marca enviada.
  - `queued` / `in_process` → se espera.
  - `draft` → se reintenta `sendNow`.
- Nunca se crea una segunda campaña para la misma edición.

### Prueba

`POST /v3/smtp/email` a una sola dirección, con asunto `[PRUEBA] ...`. No consume la lista.

### Webhook

`POST /wp-json/up10/v1/newsletter/brevo-webhook?token=...`

- Eventos: `unsubscribed`, `hard_bounce`, `spam`.
- Actualiza `up10_subscribers` si la tabla existe.
- Token en `UP10_BREVO_WEBHOOK_TOKEN`, comparado con `hash_equals()`.

### Límites

- Plan gratis de Brevo: **300 correos/día** y hasta 100.000 contactos.
- Si la lista supera 300, una campaña solo llega a 300 destinatarios ese día. Al superar ese umbral hay que pasar a plan pago.
- La edición cada 10 días (~3 al mes) entra sin problema en el plan gratis mientras la lista sea menor a 300.

---

## 9. API interna

| Ruta | Acceso | Devuelve |
|---|---|---|
| `GET /wp-json/up10/v1/newsletter/preview` | `edit_posts` | `{ data }`: próxima edición sin guardar (asunto, ítems, HTML). Acepta `window_days` |
| `GET /wp-json/up10/v1/newsletter/issues/{number}` | público | `{ data }`: edición enviada + HTML |
| `POST /wp-json/up10/v1/newsletter/brevo-webhook` | token | Procesa bajas y rebotes |

La vista previa nunca crea registros ni envía correos. El HTML para el iframe del admin se sirve por `admin-post.php?action=up10_newsletter_preview_html` con nonce y capacidad `edit_posts`.

### 9.1 Suscripción y doble opt-in

Tabla `up10_subscribers` (`includes/subscribers.php`): `email` único, `consent`, `source`, `status`, `token`, `ip`, `created_at`, `confirmed_at`, `unsubscribed_at`, `token_expires_at`, `last_sent_at`, `brevo_synced_at`. Estados: `pending`, `confirmed`, `unsubscribed`, `bounced`, `complained`.

| Ruta | Acceso | Comportamiento |
|---|---|---|
| `POST /wp-json/up10/v1/newsletter` | público | Alta: valida email + MX, consentimiento, honeypot `website`, rate limit 5/min por IP. Responde `202 { data: { status: "pending" } }`; duplicados y honeypot no revelan si el correo existe |
| `GET /wp-json/up10/v1/newsletter/confirm?token=...` | público | Página HTML de confirmación; pasa `pending` a `confirmed`, guarda `confirmed_at` y sincroniza el contacto a la lista de Brevo |
| `GET /wp-json/up10/v1/newsletter/unsubscribe?token=...` | público | Página HTML de baja; marca `unsubscribed` y bloquea el contacto en Brevo |

- El correo de confirmación sale por Brevo transaccional (`/smtp/email`) con el remitente de la newsletter, enlace con token de 64 hex y vigencia de 7 días.
- Si el correo ya está confirmado no se reenvía; si está pendiente se reenvía solo cuando pasaron 10 minutos o el token venció.
- Un suscriptor `unsubscribed`, `bounced` o `complained` puede volver a suscribirse: se genera token nuevo y estado `pending`.
- La sincronización con Brevo ocurre al confirmar; si falla, un cron horario (`up10_subscribers_sync`) reintenta los confirmados con `brevo_synced_at IS NULL`.
- El webhook de Brevo traduce eventos: `unsubscribed` → `unsubscribed`, `hard_bounce` → `bounced`, `spam` → `complained`.
- Admin **Newsletters → Suscriptores**: totales por estado, últimos 200 suscriptores y export CSV (solo `manage_options`).
- El formulario del frontend llama al endpoint real con honeypot y `source: "home"`.

---

## 10. WP-CLI

```bash
wp up10 newsletter-preview           # próxima edición, sin guardar
wp up10 newsletter-build             # guarda la edición pendiente
wp up10 newsletter-send-test 12 mail@ejemplo.cl
wp up10 newsletter-send 12           # envío manual (si auto_send = off)
wp up10 newsletter-reset-schedule    # recalcula la próxima fecha
```

---

## 11. Estados

| Estado | Significado |
|---|---|
| `ready` | Generada, esperando envío manual o el próximo ciclo |
| `sending` | Brevo aceptó y está procesando |
| `sent` | Enviada; fecha y campaña guardadas |
| `failed` | Falló el envío; se reintenta sin crear otra edición |

---

## 12. Legal y deliverability

- **Doble opt-in** en WordPress antes de sincronizar a Brevo (spec 06 §8).
- Evidencia de consentimiento y baja en `up10_subscribers`.
- `List-Unsubscribe` y baja gestionados por Brevo.
- Ley 21.719: finalidad, responsable, conservación y derechos en la política de privacidad.
- **Dominio:** verificar `mail.up10.cl` en Brevo (Brevo code + DKIM + DMARC).
- **SPF:** el wizard actual de Brevo **no pide SPF**; autentica con DKIM. No tocar el SPF de Hostinger. Si una versión futura lo solicita, sumar el `include` sin reemplazar el existente.
- Remitente `newsletter@mail.up10.cl`; no requiere buzón, pero sí subdominio verificado.
- Reply-To a `prensa@up10.cl`, que ya es el correo público del sitio.

---

## 13. Pruebas

`apps/cms/plugin/up10-core/tests/newsletter-select.php` (sin WordPress):

1. 14 candidatos, señal `exclusivo` y cupo 3 → 10 notas, hero correcto, sin duplicados.
2. Hero por `is_featured` cuando no hay señales.
3. Hero por `ultima-hora`.
4. Backfill cuando el cupo dejaría menos de 10.
5. Menos candidatos que el tamaño → devuelve todos.
6. Desempate determinista por ID.
7. Nota forzada entra con la categoría llena.
8. Posiciones consecutivas y hero en la posición 1.

`apps/cms/plugin/up10-core/tests/newsletter-brevo-payload.php`:

- `replyTo` es un string para la API de campañas.
- `previewText` toma el preheader.
- Remitente con subdominio.
- Lista y HTML correctos.
- Fechas locales de primer envío sin desfase (verano e invierno).

`apps/cms/plugin/up10-core/tests/newsletter-render.php`:

- Logo, fuentes y fallbacks presentes.
- 10 titulares, hero, 8 tarjetas de apoyo y tarjeta de cierre.
- Imágenes `email_hero` / `email_card`.
- Intro con la cantidad real de notas.
- Enlace web y baja solo en campaña; versión web sin `{{ unsubscribe }}`.
- Redes y contacto en el pie.
- Con GD disponible: se generan PNG de texto en uploads y el HTML usa esas imágenes con `alt`.

`apps/cms/plugin/up10-core/tests/newsletter-subscribers.php`:

- Token aleatorio de 64 hex.
- Payload de confirmación: remitente, destinatario, `replyTo` objeto, enlace con token y logo.
- Página HTML de confirmación/baja.
- Mapeo de eventos de Brevo (`unsubscribed`, `hard_bounce`, `spam`).

También se valida `php -l` sobre el plugin y los campos.

---

## 14. Checklist de puesta en marcha

- [ ] Crear cuenta en Brevo y verificar el correo de la cuenta.
- [ ] Verificar `mail.up10.cl` en **Settings → Senders, Domains & Dedicated IPs → Domains** (Brevo code + DKIM + DMARC).
- [ ] No modificar el SPF de Hostinger: este wizard no lo requiere.
- [ ] Opcional: quitar `up10.cl` de Brevo y sus registros de Brevo en la raíz (`brevo-code`, `brevo1/2._domainkey`), conservando SPF, DMARC, MX y DKIM de Hostinger.
- [ ] Crear la lista `up10-newsletter` en **CRM/Marketing → Contacts → Lists** y anotar su ID.
- [ ] Generar la API key v3 en **Settings → API Keys** y guardarla en `wp-config.php`.
- [ ] Definir `UP10_BREVO_WEBHOOK_TOKEN`.
- [ ] Configurar el webhook en **Settings → Webhooks** con la URL y los eventos de baja/rebote/spam.
- [ ] Probar el alta desde el formulario y confirmar el doble opt-in.
- [ ] Cargar remitente, responder a y correo de prueba en Ajustes UP10.
- [ ] Revisar `Newsletters → Vista previa` (modo últimas 10 notas) y aprobar diseño.
- [ ] Ejecutar `wp up10 newsletter-preview`.
- [ ] Ejecutar `wp up10 newsletter-send-test` y revisar Gmail/Outlook.
- [ ] Construir y desplegar el frontend con la ruta `/newsletter/:number`.
- [ ] Definir la fecha del primer envío (`newsletter_first_send_at`).
- [ ] Activar `newsletter_enabled`.

---

## 15. Pendientes

- [ ] Guardar métricas de Brevo (aperturas, clics) en la edición.
- [ ] Sync automático de bajas si el webhook no cubre todos los eventos.
- [ ] Revisar la selección después de las primeras 3 ediciones reales.
