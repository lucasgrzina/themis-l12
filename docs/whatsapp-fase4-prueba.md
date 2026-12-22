# Prueba del circuito completo — WhatsApp Fase 4

**Fecha:** 2026-12-22
**Entorno:** sandbox Meta Cloud API (número de prueba), túnel cloudflared, Reverb + queue en PHP 8.3.
**Destinatario de prueba (verificado en Meta):** +54 9 11 3429-0838 (`wa_id` 5491134290838; al enviar se usa 541134290838 sin el "9" — `WaPhone::paraEnvio`).
**Cliente de prueba:** `ZZ PRUEBA WhatsApp F4` — `cliente_id=10171` (creado solo para esta prueba; dar de baja al terminar).

## Alcance
- **4A** — sincronizar templates desde Meta + enviar template manual (fuera de ventana 24h) desde bandeja y solapa.
- **4B** — motor de avisos: mapeo evento↔template (admin Plantillas) + avisar a cliente sin conversación previa.

## Estado inicial (preparación)
| Chequeo | Resultado |
|---|---|
| App responde (HTTP) | ✅ 200 |
| PHP 8.3 | ✅ 8.3.26 |
| cloudflared corriendo | ✅ túnel `jazz-mounting-foam-hidden.trycloudflare.com` |
| Templates en BD (sync previo) | ✅ 8 (ver abajo) |
| Contactos WA | 0 (data demo limpiada) |
| Config | sandbox=true, phone_number_id=1345511638648594, waba_id=1119111663898657, api v23.0, token OK (205 chars) |

### Los 8 templates sincronizados
Son los de **muestra que Meta provisiona en WABA de prueba** + algunos de pruebas previas:

| id | meta_name | idioma | estado | categoría | #vars |
|----|-----------|--------|--------|-----------|-------|
| 1 | appointment_reminder | es_AR | APPROVED | UTILITY | 3 |
| 2 | appointment_reminder_ | es_AR | APPROVED | UTILITY | 3 |
| 3 | turno | es_AR | APPROVED | UTILITY | 3 |
| 4 | jaspers_market_order_confirmation_v1 | en_US | APPROVED | UTILITY | 3 |
| 5 | jaspers_market_media_carousel_v1 | en_US | APPROVED | MARKETING | 0 |
| 6 | hello_world | en_US | APPROVED | UTILITY | 0 |
| 7 | jaspers_market_plain_text_v1 | en_US | APPROVED | MARKETING | 0 |
| 8 | jaspers_market_image_cta_v1 | en_US | APPROVED | MARKETING | 0 |

---

## Registro de acciones

### Acción 1 — 4A · Sincronizar desde Meta
- **Dónde:** vista `WhatsApp → Plantillas` (`/whatsapp/plantillas`), botón "Sincronizar desde Meta".
- **Resultado:** ✅ banner verde *"Listas 8 plantillas: 0 nuevas, 8 actualizadas"* con el detalle (estado + #vars de cada una). Upsert idempotente contra Meta OK.
- **Origen de los 8 templates:** son los de **muestra que Meta provisiona en WABA de prueba** (`hello_world` + 5 `jaspers_market_*`) más 3 de pruebas previas (`appointment_reminder`, `appointment_reminder_`, `turno`). No fueron creados por el usuario.

### Acción 2 — 4B · Mapear evento ↔ plantilla
- **Dónde:** misma vista, fila `turno`, selector de Evento → "Cambio de estado de trámite", botón guardar.
- **Resultado:** ✅ banner *"Plantilla 'turno' actualizada"*; la fila quedó mapeada.
- **Catálogo de eventos (UI):** Bienvenida / inicio de gestión · Cambio de estado de trámite · Vencimiento / fecha próxima · Aviso general.

### Acción 3 — 4B · Regla "un evento → una sola plantilla"
- **Dónde:** fila `appointment_reminder` → mismo evento "Cambio de estado", guardar.
- **Resultado:** ✅ en BD **solo `appointment_reminder` quedó en `cambio_estado`**; `turno` se liberó automáticamente (`evento = null`). La regla funciona server-side (`actualizarTemplate` libera las demás).
- **Nota UX menor:** la UI no refresca visualmente la fila liberada hasta recargar la página (la fila `turno` seguía mostrando el evento viejo hasta el refresh).

### Acción 4 — 4B · Avisar a cliente SIN conversación previa (inicia hilo)
- **Dónde:** ficha del cliente `10171` → solapa **WhatsApp** → "Enviar plantilla al cliente" → plantilla `turno`, 3 variables (`Lucas` / `Lunes 29/12 a las 10:00` / `Oficina CVA, Piso 3`).
- **Vista previa en vivo:** ✅ sustituyó las 3 variables correctamente; el botón Enviar se habilitó recién con todas completas (validación OK).
- **Resultado:** ✅ Meta aceptó el envío (`wamid` real guardado en `wa_message_id`). `resolverContacto` **creó el `wa_contacto` (wa_id 5491134290838) y lo vinculó al cliente 10171** (`lead_estado=convertido`, nota "Conversación iniciada por aviso automático"). El saliente se registró (`WaMensaje` id=1, tipo=template) y se renderizó en el hilo (burbuja verde, ✓).
- **Nota Meta:** la respuesta trajo `message_status: "held_for_quality_assessment"` → Meta retiene el mensaje para evaluar la calidad de la plantilla (comportamiento normal con plantillas/números nuevos; no es un error del código).

### Acción 5 — 4A · Enviar template desde conversación ABIERTA (ventana cerrada)
- **Dónde:** misma solapa, ahora con hilo → botón "Enviar plantilla" del pie → plantilla `hello_world` (0 variables).
- **Resultado:** ✅ envío por `conversaciones/{id}/enviar-template`; `WaMensaje` id=2 registrado con `wamid` real y renderizado en vivo en el hilo (08:05, ✓). Cubre el caso **sin variables**.

### Acción 6 — Bandeja global
- **Dónde:** `WhatsApp → Bandeja` (`/whatsapp`).
- **Resultado:** ✅ la conversación aparece en el listado ("ZZ PRUEBA WhatsApp F4", último mensaje 08:05). Al abrirla muestra el hilo completo (2 salientes), el **chip azul del cliente vinculado** y el botón "Enviar plantilla". Clasifica bajo filtro "Clientes".

---

## Resultado

| Caso | Camino | Estado |
|---|---|---|
| 4A — Sincronizar desde Meta | `POST whatsapp/templates/sync` | ✅ |
| 4B — Mapear evento↔plantilla | `PUT whatsapp/templates/{id}` | ✅ |
| 4B — Regla 1 evento = 1 plantilla | server-side | ✅ |
| 4B — Avisar cliente sin conversación | `POST whatsapp/clientes/{id}/avisar` + `resolverContacto` | ✅ |
| 4A — Enviar template (ventana cerrada) | `POST whatsapp/conversaciones/{id}/enviar-template` | ✅ |
| Preview en vivo + validación de variables | front `EnviarTemplate.vue` | ✅ |
| Hilo + vínculo cliente + Bandeja | `Bandeja.vue` / `SolapaWhatsapp.vue` | ✅ |

**Conclusión:** el circuito completo de Fase 4 funciona end-to-end. Los 2 mensajes fueron **aceptados por Meta con `wamid`**; quedan en `estado=sent` porque Meta retuvo por evaluación de calidad y aún no llegó el `statuses` (`delivered`).

## Observaciones / pendientes detectados
1. **No llegó `delivered`** (ambos quedan en `sent`): esperable por `held_for_quality_assessment`. Confirmar en el teléfono si los mensajes se recibieron, y revisar que el webhook de `statuses` esté registrado con la URL del túnel actual.
2. **Nota UX:** al mapear un evento ya ocupado, la UI no refresca visualmente la fila que se libera (sí se persiste bien). Mejora menor: recargar esa fila tras guardar.
3. **Tipo de teléfono "WhatsApp"** aparece como `undefined` en el listado de clientes (el catálogo de tipos no lo reconoce). Cosmético.
4. **Enganche automático de eventos (4B parte 2):** sigue pendiente — el mapeo evento↔plantilla ya persiste, pero falta llamar `avisarPorEvento` desde los eventos reales de Themis.

## Fase 4B parte 2 — avisos por evento (bienvenida / aviso_general)

Decisión: ambos **manuales, sin auto-disparo** (bienvenida NO se cuelga del alta de cliente; es la que abre la ventana de 24h). Primero backend + tests; la UI se engancha en un paso posterior.

### Backend agregado
- `WhatsappAPIController::eventos()` → **GET `whatsapp/eventos`**: catálogo `WaTemplate::EVENTOS` + la plantilla aprobada mapeada a cada evento (con sus variables). Para que la UI sepa, por evento, qué plantilla se usará y qué variables pedir.
- `WhatsappAPIController::avisarClientePorEvento()` → **POST `whatsapp/clientes/{clienteId}/avisar-evento`** body `{ evento, variables }`: dispara `WhatsAppNotifier::avisarPorEvento` (usa la plantilla mapeada al evento). Manual; no engancha eventos del dominio. Ambas rutas bajo `can:whatsapp:U`.
- Sin cambios en `ClienteObserver` (sigue solo con `deleted`): **bienvenida queda sin auto-disparo**, como se pidió.

### Smoke tests (bootstrap standalone PHP 8.3) — todos OK
- `eventos()`: `bienvenida→turno` (3 vars), `aviso_general→hello_world` (0 vars), `cambio_estado→appointment_reminder`, `vencimiento→null`.
- Validaciones **sin enviar**: evento sin plantilla → "No hay plantilla"; faltan variables → "Faltan variables de la plantilla".
- **Envío real** `aviso_general` (hello_world) al cliente 10171 → `ok` + `wamid` real, `WaMensaje #3` registrado (reusa la conversación existente).
- Rutas registradas verificadas en `route:list`.

### UI agregada y PROBADA en navegador ✅
- `EnviarTemplate.vue` extendido con **modo evento** (prop `evento`): en vez del selector, carga la plantilla mapeada vía `GET whatsapp/eventos`, muestra "Plantilla asociada: …", variables + preview, y envía por `POST whatsapp/clientes/{id}/avisar-evento`. Si el evento no tiene plantilla mapeada, muestra un aviso para mapearla en *Plantillas WA*.
- `SolapaWhatsapp.vue`: botones **"Enviar bienvenida"** / **"Enviar aviso general"** en el callout "sin conversación" y en el pie de "ventana cerrada"; modal en modo evento (`mostrarEvento` + `eventoActivo` + `abrirEvento()`).
- `npm run dev` compiló OK.
- **Prueba visual (cliente 10171):** botones visibles; modal "Aviso general" (hello_world, 0 vars) con preview correcto; modal "Bienvenida" (turno, 3 vars) con validación + preview; **envío real desde la UI** → `WaMensaje #4` (`user_id=587`, wamid real) apareció en el hilo. GOTCHA: en dev el bundle `/js/app.js` no lleva hash → **hard-reload** (Ctrl+Shift+R) para ver cambios de front.

### Pendiente de esta parte
- Los mapeos actuales (`bienvenida→turno`, `aviso_general→hello_world`) son de **prueba**; en prod hay que mapear plantillas reales aprobadas con ese contenido.
- (Opcional) Mismos botones en la Bandeja global: hoy solo en la solapa del cliente (avisar-evento es por cliente; en bandeja un lead sin cliente no aplica).

## Limpieza post-prueba
- Cliente de prueba `ZZ PRUEBA WhatsApp F4` (`cliente_id=10171`) + su `wa_contacto` (id=1) + `WaMensaje` id=1,2: **dar de baja al terminar** si no se quieren conservar.
- Mapeo `appointment_reminder → cambio_estado`: quedó seteado en el entorno de prueba (inofensivo; el motor automático no está enganchado). Revertir si se quiere dejar limpio.
