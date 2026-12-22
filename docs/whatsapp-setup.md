# WhatsApp Cloud API — Puesta en marcha (Themis)

Guía para conectar Themis con WhatsApp. Dos etapas:

1. **Sandbox / número de prueba** (ahora): construir y probar envío + recepción con el número de prueba gratuito de Meta. No afecta el número real del estudio.
2. **Coexistence** (después, Fase 5): onboardear el número productivo que hoy usan en la app **WhatsApp Business**, para que la app del celular y la Cloud API compartan el mismo número.

> **Importante:** un WABA creado "a mano" desde una app de desarrollador **no** se puede onboardear por Coexistence. Por eso el sandbox es solo para desarrollo; la Coexistence real se hace sobre el número productivo con Embedded Signup (ver §8).

Los nombres exactos de los menús en `developers.facebook.com` / `business.facebook.com` cambian seguido; los pasos conceptuales se mantienen.

---

## 1. Requisitos

- Cuenta de Meta con acceso de **Tech Provider** (ya lo tenés).
- Una **Meta App** tipo *Business* con el producto **WhatsApp** agregado.
- Un **Meta Business Portfolio** (Business Manager) verificado (para el token permanente y la Coexistence).
- Para producción: el webhook necesita una **URL HTTPS pública 24/7**. Para desarrollo local, un túnel (ngrok / cloudflared).

---

## 1.bis ¿Qué perfil de Meta uso?

| Recurso | Dónde vive | De quién |
|---|---|---|
| **App de Meta** (producto WhatsApp) | Tu Business Portfolio (**Tech Provider**) | Tuya — la administrás vos |
| **Número de prueba (sandbox)** | Dentro de tu App | Tuyo (automático, gratis, solo dev) |
| **WABA + número productivo** (el real del estudio) | Portfolio del **cliente** (Campos Valeiras / Themis) | Del cliente |

- **Sandbox → con tu perfil Tech Provider.** El número de prueba se crea automáticamente dentro de tu App; no involucra al cliente, no se factura y **no sirve para producción ni para Coexistence**. Es solo para construir/probar Themis.
- **Producción → el número real lo mantiene el cliente** en su Portfolio y te lo **comparte a tu App vía Embedded Signup** (igual para Coexistence, §8). La facturación queda en el WABA del cliente; vos quedás como su Tech Provider. Ahí cambiás `WHATSAPP_PHONE_NUMBER_ID` / `WHATSAPP_WABA_ID` / `WHATSAPP_TOKEN` por los del número real.

## 2. Crear / identificar la App

1. `developers.facebook.com` → **My Apps** → **Create App** → tipo **Business**.
2. En el panel de la app, agregá el producto **WhatsApp** → **Set up**.
3. Asociá (o creá) el **Business Portfolio**.

> **Nota sobre "tipo Business":** Meta eliminó la pantalla de tipo (Business/Consumer); ahora las apps se crean por *casos de uso* y quedan ligadas a un Business Portfolio. Si la URL de tu app trae `business_id=...`, ya está vinculada: estás bien. **App Mode: Development** es lo correcto para sandbox (el número de prueba funciona en Development). La *verificación del negocio* recién hace falta para producción.

Al entrar a **WhatsApp → API Setup** (o "Quickstart") vas a ver:
- un **número de prueba** (test number) ya provisto por Meta,
- su **Phone number ID** → `WHATSAPP_PHONE_NUMBER_ID`,
- el **WhatsApp Business Account (WABA) ID** → `WHATSAPP_WABA_ID`,
- un **token temporal** (dura ~24 hs) → `WHATSAPP_TOKEN`,
- el campo **To** → **Manage phone number list / Add recipient** para cargar **hasta 5 destinatarios** verificados.

⚠️ En el código se usa el **Phone number ID**, NO el número ni el WABA ID:
- usar el WABA ID como emisor → **error 100**;
- token temporal vencido → **error 190** (regenerá el token o usá uno permanente, §7).

Anotá: `Phone number ID`, `WABA ID`, `token temporal`.

---

## 3. Probar el envío (sandbox)

1. En **API Setup**, agregá tu propio celular como **recipient** y verificá el código.
2. Con el botón **Send message** Meta manda la plantilla `hello_world`. Si llega, el canal de salida funciona.
3. (Opcional) Lo mismo desde Themis una vez cargadas las variables (§4), usando `WhatsAppClient::enviarTemplate($tuNumero, 'hello_world', 'en_US')`.

> En sandbox **solo** se puede iniciar con **plantillas** y **solo** a los destinatarios verificados.

---

## 4. Variables en el `.env` de Themis

Agregá/edita estas claves (ya están contempladas en `config/themis.php`):

```dotenv
WHATSAPP_ENABLED=true
WHATSAPP_SANDBOX=true

# De WhatsApp → API Setup
WHATSAPP_PHONE_NUMBER_ID=xxxxxxxxxxxxxxx
WHATSAPP_WABA_ID=xxxxxxxxxxxxxxx
WHATSAPP_TOKEN=EAAG...        # temporal ahora; permanente en producción (§7)
WHATSAPP_API_VERSION=v21.0

# El verify token lo elegís vos (cualquier string); tiene que coincidir en Meta (§5)
WHATSAPP_VERIFY_TOKEN=themis-wa-webhook-2026
# App secret: App Settings → Basic → "App secret" (para validar la firma de los webhooks)
WHATSAPP_APP_SECRET=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

Después de editar `.env`: `php artisan config:clear`.

> Mientras `WHATSAPP_APP_SECRET` esté vacío, el webhook **no valida la firma** (cómodo para probar en local). Cargalo antes de producción.

---

## 5. Registrar el webhook

Themis ya expone:
- `GET  /api/webhooks/whatsapp` → verificación (responde el `hub.challenge`).
- `POST /api/webhooks/whatsapp` → recepción (valida firma, encola y responde 200).

### 5.1 URL pública

- **Producción:** `https://TU_DOMINIO/api/webhooks/whatsapp`.
- **Local:** levantá un túnel, p. ej. `ngrok http 80` (o el puerto de tu vhost), y usá la URL `https://xxxx.ngrok-free.app/api/webhooks/whatsapp`.

### 5.2 Configurar en Meta

1. **WhatsApp → Configuration → Webhook** → **Edit**.
2. **Callback URL:** la URL de arriba.
3. **Verify token:** el mismo valor que `WHATSAPP_VERIFY_TOKEN`.
4. Meta hace un `GET` de verificación; si el token coincide, queda **Verified**.
5. **Webhook fields → Subscribe** a (mínimo):
   - `messages` → mensajes entrantes + estados de entrega.
   - (Coexistence, §8) `message_echoes` / *smb_message_echoes* → lo que se manda desde la app del celular.
   - (Coexistence) *history* y *contacts* → sincronización inicial.

---

## 6. Probar la recepción

### 6.1 Con Meta
Escribí desde un celu **al número de prueba** (o, en sandbox, usá un destinatario verificado). El mensaje tiene que aparecer en la **Bandeja de WhatsApp** de Themis.

### 6.2 Sin Meta (inyectar un webhook local)
Útil para probar la UI sin configurar nada en Meta. Con `WHATSAPP_APP_SECRET` vacío y un worker corriendo:

```bash
# Terminal 1: worker (con el binario PHP 8.3)
php artisan queue:work

# Terminal 2: simular un mensaje entrante (ajustá la URL base a tu entorno)
curl -X POST "http://themis.local/api/webhooks/whatsapp" \
  -H "Content-Type: application/json" \
  --data-raw '{
    "object":"whatsapp_business_account",
    "entry":[{"id":"WABA","changes":[{"field":"messages","value":{
      "messaging_product":"whatsapp",
      "contacts":[{"profile":{"name":"Prueba Local"},"wa_id":"5491155551234"}],
      "messages":[{"from":"5491155551234","id":"wamid.LOCALTEST1","timestamp":"1733000000","type":"text","text":{"body":"Hola, mensaje de prueba local"}}]
    }}]}]
  }'
```

Debería aparecer un contacto nuevo con ese mensaje en la bandeja. (Si preferís procesarlo sin worker, poné `QUEUE_CONNECTION=sync` temporalmente.)

---

## 7. Token permanente (producción)

El token de API Setup caduca a las 24 hs. Para producción:

1. `business.facebook.com` → **Business Settings → Users → System Users** → **Add** (rol *Admin* o *Employee*).
2. **Assign assets:** asigná la **App** y el **WABA** al system user.
3. **Generate token:** elegí la app y los permisos:
   - `whatsapp_business_messaging`
   - `whatsapp_business_management`
4. Copiá el token (no caduca salvo que lo revoques) → `WHATSAPP_TOKEN` en el `.env` de producción.

---

## 8. Coexistence (Fase 5 — número productivo)

Para que el número que hoy usan en **WhatsApp Business** quede también en la Cloud API:

1. El número debe estar **activo en la app WhatsApp Business** (no la app común) y con uso previo.
2. Se onboardea con **Embedded Signup** activando **Coexistence** (no se migra "a lo bruto"): se mantiene la app del celular.
3. Meta sincroniza **contactos** y **~6 meses de historial**, y empieza a mandar **echoes** (`smb_message_echoes`) de lo que se escribe desde el celular.
4. Suscribí los webhook fields de echoes / history (§5.2).
5. Facturación: lo enviado desde la app del celu es gratis; lo enviado por API se factura normal.
6. El *offboarding* se hace desde la app (la Deregister API no aplica a números en Coexistence).

> Themis ya distingue y guarda los `echoes` (dirección `echo`), así que la bandeja no queda "ciega" ante lo que respondan desde el teléfono.

---

## 9. Levantar los procesos (con PHP 8.3)

El CLI `php` por defecto es 7.4; la app corre en 8.3. Usá el binario correcto:

```bash
# Windows / Laragon
C:\laragon\bin\php\php-8.3.26-Win32-vs16-x64\php.exe artisan queue:work
C:\laragon\bin\php\php-8.3.26-Win32-vs16-x64\php.exe artisan reverb:start
```

En producción, ambos bajo **supervisor** (o equivalente) para que reinicien solos. El webhook está dentro del grupo `api` con `throttle:60,1`; si el volumen lo justifica, subí ese límite para el webhook.

---

## 10. Checklist

- [ ] App Business con producto WhatsApp.
- [ ] Phone number ID, WABA ID y token en `.env` (`WHATSAPP_*`).
- [ ] `php artisan config:clear`.
- [ ] Webhook verificado en Meta (verify token coincide).
- [ ] Suscripto a `messages` (+ echoes/history para Coexistence).
- [ ] `WHATSAPP_APP_SECRET` cargado (producción).
- [ ] `queue:work` y `reverb:start` corriendo (PHP 8.3).
- [ ] Prueba de envío (`hello_world`) y de recepción OK.
- [ ] Token permanente de System User (producción).
- [ ] (Fase 5) Coexistence onboardeada sobre el número productivo.
