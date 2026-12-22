<template>
  <div class="wa-bandeja">
    <div class="row">
      <!-- Lista de conversaciones -->
      <div class="col-sm-4 col-md-4 wa-col-lista">
        <div class="box box-success wa-box">
          <div class="box-header with-border">
            <div class="input-group input-group-sm">
              <input v-model="q" @input="buscarDebounced" type="text" class="form-control"
                     placeholder="Buscar nombre, teléfono o CUIT...">
              <span class="input-group-addon"><i class="fa fa-search"></i></span>
            </div>
            <div class="btn-group btn-group-sm wa-filtros" role="group">
              <button type="button" class="btn" :class="filtro==='todas'?'btn-success':'btn-default'" @click="setFiltro('todas')">Todas</button>
              <button type="button" class="btn" :class="filtro==='leads'?'btn-success':'btn-default'" @click="setFiltro('leads')">Leads</button>
              <button type="button" class="btn" :class="filtro==='clientes'?'btn-success':'btn-default'" @click="setFiltro('clientes')">Clientes</button>
              <button type="button" class="btn" :class="filtro==='descartados'?'btn-success':'btn-default'" @click="setFiltro('descartados')" title="Leads descartados">Descartados</button>
            </div>
          </div>
          <div class="box-body no-padding wa-lista">
            <pulse-loader v-if="cargando" :loading="true" color="#00a65a"></pulse-loader>
            <p v-if="!cargando && conversaciones.length===0" class="text-muted text-center" style="padding:20px;">
              Sin conversaciones.
            </p>
            <ul class="wa-conv-list">
              <li v-for="c in conversaciones" :key="c.id"
                  :class="['wa-conv', {activa: activa && activa.id===c.id}]"
                  @click="abrir(c)">
                <div class="wa-avatar">{{ inicial(c) }}</div>
                <div class="wa-conv-info">
                  <div class="wa-conv-top">
                    <span class="wa-nombre">{{ titulo(c) }}</span>
                    <span class="wa-time">{{ horaCorta(c.ultimo_mensaje_at) }}</span>
                  </div>
                  <div class="wa-conv-bottom">
                    <span class="wa-preview">{{ c.preview }}</span>
                    <span v-if="c.no_leidos>0" class="badge bg-green">{{ c.no_leidos }}</span>
                  </div>
                  <span v-if="!c.cliente_id" class="label label-warning wa-lead">Lead</span>
                </div>
              </li>
            </ul>
          </div>
        </div>
      </div>

      <!-- Hilo de la conversacion -->
      <div class="col-sm-8 col-md-8 wa-col-chat">
        <div class="box box-success wa-box">
          <div v-if="!activa" class="wa-vacio text-muted text-center">
            <i class="fa fa-whatsapp fa-4x"></i>
            <p>Elegí una conversación para ver el hilo.</p>
          </div>
          <template v-else>
            <div class="box-header with-border wa-chat-header">
              <h4 class="box-title">
                {{ titulo(activa) }}
                <small class="text-muted">{{ activa.telefono }}</small>
              </h4>
              <div class="pull-right wa-header-acciones">
                <span v-if="activa.cliente">
                  <span class="label label-primary"><i class="fa fa-user"></i> {{ activa.cliente.nombre_completo }}</span>
                  <button v-can="'whatsapp:U'" class="btn btn-xs btn-link wa-desvincular" :disabled="accionando" @click="desvincular" title="Desvincular del cliente">
                    <i class="fa fa-unlink"></i>
                  </button>
                </span>
                <span v-else-if="activa.cliente_id" class="label label-primary"><i class="fa fa-user"></i> Cliente #{{ activa.cliente_id }}</span>
                <span v-else class="label label-warning">Lead sin vincular</span>

                <!-- Acciones de lead (recepcionistas) -->
                <span v-if="!activa.cliente_id" v-can="'whatsapp:U'" class="wa-lead-acciones">
                  <template v-if="!activa.archivada">
                    <button class="btn btn-xs btn-success" :disabled="accionando" @click="abrirVincular">
                      <i class="fa fa-link"></i> Vincular
                    </button>
                    <button class="btn btn-xs btn-default" :disabled="accionando" @click="nuevoClienteDesdeLead">
                      <i class="fa fa-user-plus"></i> Nuevo cliente
                    </button>
                    <button class="btn btn-xs btn-default" :disabled="accionando" @click="descartar" title="Descartar lead">
                      <i class="fa fa-ban"></i>
                    </button>
                  </template>
                  <button v-else class="btn btn-xs btn-warning" :disabled="accionando" @click="reactivar">
                    <i class="fa fa-undo"></i> Reactivar
                  </button>
                </span>

                <span v-if="activa.ventana_abierta" class="label label-success" title="Se puede responder con mensaje libre">Ventana 24h abierta</span>
                <span v-else class="label label-default" title="Fuera de la ventana: requiere plantilla">Ventana cerrada</span>
              </div>
            </div>
            <div class="box-body wa-mensajes" ref="hilo">
              <pulse-loader v-if="cargandoMsgs" :loading="true" color="#00a65a"></pulse-loader>
              <div v-for="m in mensajes" :key="m.id" :class="['wa-msg', claseMsg(m)]">
                <div class="wa-burbuja">
                  <template v-if="esMediaMsg(m)">
                    <img v-if="esImagen(m) && m.media_url" :src="m.media_url" class="wa-media-img" @click="verImagen(m)">
                    <audio v-else-if="m.tipo==='audio' && m.media_url" :src="m.media_url" controls class="wa-media-audio"></audio>
                    <video v-else-if="m.tipo==='video' && m.media_url" :src="m.media_url" controls class="wa-media-video"></video>
                    <a v-else-if="m.media_url" :href="m.media_url" target="_blank" class="wa-media-doc">
                      <i :class="iconoTipo(m.tipo)"></i> {{ m.media_nombre || etiquetaTipo(m.tipo) }}
                    </a>
                    <span v-else class="wa-media text-muted"><i :class="iconoTipo(m.tipo)"></i> {{ etiquetaTipo(m.tipo) }} (no disponible)</span>
                    <span v-if="m.cuerpo" class="wa-texto wa-caption">{{ m.cuerpo }}</span>
                    <div v-if="activa.cliente_id" class="wa-doc-accion">
                      <span v-if="m.documento_cliente_id" class="text-green"><i class="fa fa-check-circle"></i> En Docs</span>
                      <button v-else class="btn btn-xs btn-default" :disabled="m._guardando" @click="guardarDoc(m)">
                        <i class="fa fa-folder-open-o"></i> {{ m._guardando ? 'Guardando...' : 'Guardar en Docs' }}
                      </button>
                    </div>
                  </template>
                  <span v-else class="wa-texto">{{ m.cuerpo }}</span>
                  <span class="wa-msg-meta">
                    {{ horaCorta(m.wa_timestamp || m.created_at) }}
                    <i v-if="m.direccion!=='in'" :class="iconoEstado(m.estado)"></i>
                  </span>
                </div>
              </div>
            </div>

            <div class="box-footer wa-compositor" v-can="'whatsapp:U'">
              <div v-if="waError" class="wa-error">
                <i class="fa fa-exclamation-circle"></i> {{ waError }}
                <a href="javascript:void(0)" class="wa-error-x" @click="waError=null"><i class="fa fa-times"></i></a>
              </div>
              <template v-if="activa.ventana_abierta">
                <div v-if="adjunto" class="wa-adjunto-chip">
                  <i :class="iconoTipo(tipoAdjunto)"></i>
                  <span class="wa-adjunto-nombre">{{ adjunto.name }}</span>
                  <a href="javascript:void(0)" class="wa-adjunto-x" @click="quitarAdjunto" title="Quitar adjunto"><i class="fa fa-times"></i></a>
                </div>
                <div class="wa-input-row">
                  <label class="btn btn-default btn-sm wa-attach" title="Adjuntar archivo">
                    <i class="fa fa-paperclip"></i>
                    <input ref="file" type="file" @change="elegirAdjunto" style="display:none">
                  </label>
                  <textarea v-model="texto" rows="1" class="form-control input-sm wa-textarea"
                            :placeholder="adjunto ? 'Agregá un comentario (opcional)...' : 'Escribí un mensaje...'"
                            :disabled="enviando" @keydown.enter.exact.prevent="enviar"></textarea>
                  <button class="btn btn-success btn-sm wa-send" :disabled="enviando || (!texto.trim() && !adjunto)" @click="enviar">
                    <i :class="enviando ? 'fa fa-spinner fa-spin' : 'fa fa-paper-plane'"></i>
                  </button>
                </div>
              </template>
              <div v-else class="wa-cerrada">
                <span class="text-muted">
                  <i class="fa fa-lock"></i>
                  Ventana de 24h cerrada. Para escribir fuera de la ventana se usa una plantilla aprobada.
                </span>
                <button class="btn btn-success btn-sm pull-right" @click="mostrarTemplate = true">
                  <i class="fa fa-commenting-o"></i> Enviar plantilla
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- Vincular lead a cliente existente -->
    <vincular-lead v-model="mostrarVincular" :contacto="activa" @vinculado="onVinculado"></vincular-lead>

    <!-- Crear cliente nuevo desde el lead (wizard Alta rápida con el teléfono precargado) -->
    <alta-rapida v-model="mostrarAlta" :prefill-telefono="prefillTelefono" @created="onClienteCreado" @open="abrirFichaCliente"></alta-rapida>

    <!-- Enviar plantilla aprobada (fuera de la ventana de 24h) -->
    <enviar-template v-model="mostrarTemplate" :contacto="activa" @enviado="onTemplateEnviado"></enviar-template>
  </div>
</template>

<script>
import Api from '../../../api'
import whatsappHilo from '../../../mixins/whatsappHilo'
import VincularLead from './VincularLead.vue'
import EnviarTemplate from './EnviarTemplate.vue'
import AltaRapida from '../Clientes/AltaRapida.vue'

export default {
  name: 'WhatsappBandeja',
  mixins: [whatsappHilo],
  components: { VincularLead, EnviarTemplate, AltaRapida },
  data () {
    return {
      conversaciones: [],
      activa: null,
      mensajes: [],
      filtro: 'todas',
      q: '',
      cargando: false,
      cargandoMsgs: false,
      texto: '',
      adjunto: null,
      enviando: false,
      accionando: false,
      mostrarVincular: false,
      mostrarAlta: false,
      mostrarTemplate: false,
      prefillTelefono: '',
      _debounce: null,
      _canal: null
    }
  },
  computed: {
    tipoAdjunto () {
      if (!this.adjunto) return 'document'
      const t = this.adjunto.type || ''
      if (t.indexOf('image/') === 0) return 'image'
      if (t.indexOf('audio/') === 0) return 'audio'
      if (t.indexOf('video/') === 0) return 'video'
      return 'document'
    }
  },
  mounted () {
    this.cargarConversaciones()
    this.suscribir()
  },
  beforeDestroy () {
    if (window.Echo && this._canal) {
      window.Echo.leave('whatsapp')
    }
  },
  methods: {
    cargarConversaciones () {
      this.cargando = true
      const url = 'whatsapp/conversaciones?filtro=' + this.filtro + '&q=' + encodeURIComponent(this.q) + '&per_page=30'
      Api.get(url).then((resp) => {
        const pag = resp.data || {}
        this.conversaciones = pag.data || []
        this.cargando = false
      }).catch(() => { this.cargando = false })
    },
    abrir (c) {
      this.activa = c
      this.texto = ''
      this.quitarAdjunto()
      this.cargarMensajes(c.id)
      if (c.no_leidos > 0) {
        Api.request('PUT', 'whatsapp/conversaciones/' + c.id + '/leido')
        c.no_leidos = 0
      }
    },
    cargarMensajes (id) {
      this.cargandoMsgs = true
      this.mensajes = []
      Api.get('whatsapp/conversaciones/' + id + '/mensajes?per_page=50').then((resp) => {
        const pag = resp.data || {}
        // la API devuelve mas nuevos primero; los mostramos cronologicos
        this.mensajes = (pag.data || []).slice().reverse()
        this.cargandoMsgs = false
        this.$nextTick(this.scrollAbajo)
      }).catch(() => { this.cargandoMsgs = false })
    },
    elegirAdjunto (ev) {
      const f = ev.target.files && ev.target.files[0]
      this.adjunto = f || null
    },
    quitarAdjunto () {
      this.adjunto = null
      if (this.$refs.file) this.$refs.file.value = ''
    },
    enviar () {
      if (this.enviando || !this.activa) return
      const texto = this.texto.trim()
      if (!texto && !this.adjunto) return
      this.enviando = true

      let req
      if (this.adjunto) {
        const fd = new FormData()
        fd.append('archivo', this.adjunto)
        if (texto) fd.append('caption', texto)
        req = Api.request('POST', 'whatsapp/conversaciones/' + this.activa.id + '/enviar-media', fd)
      } else {
        req = Api.request('POST', 'whatsapp/conversaciones/' + this.activa.id + '/enviar', { texto })
      }

      req.then((result) => {
        const m = (result.data && result.data.data) || null
        if (m && !this.mensajes.some((x) => x.id === m.id)) {
          this.mensajes.push(m)
          this.$nextTick(this.scrollAbajo)
        }
        this.texto = ''
        this.quitarAdjunto()
        this.enviando = false
        this.cargarConversaciones()
      }).catch((e) => {
        this.enviando = false
        const msg = (e.response && e.response.data && e.response.data.message) || 'No se pudo enviar el mensaje.'
        this.mostrarError(msg)
      })
    },
    verImagen (m) {
      if (m.media_url) window.open(m.media_url, '_blank')
    },
    suscribir () {
      if (!window.Echo) return
      this._canal = window.Echo.private('whatsapp')
      this._canal.listen('.wa.mensaje', (e) => this.onNuevo(e))
    },
    onNuevo (e) {
      // Si es de la conversacion abierta, lo agregamos al hilo.
      if (this.activa && e.wa_contacto_id === this.activa.id) {
        if (!this.mensajes.some((m) => m.id === e.id)) {
          this.mensajes.push(e)
          this.$nextTick(this.scrollAbajo)
        }
        if (e.direccion === 'in') {
          Api.request('PUT', 'whatsapp/conversaciones/' + this.activa.id + '/leido')
        }
      }
      // Refrescamos la lista para orden, preview y badges.
      this.cargarConversaciones()
    },
    setFiltro (f) {
      this.filtro = f
      this.cargarConversaciones()
    },
    buscarDebounced () {
      clearTimeout(this._debounce)
      this._debounce = setTimeout(this.cargarConversaciones, 350)
    },
    scrollAbajo () {
      const el = this.$refs.hilo
      if (el) el.scrollTop = el.scrollHeight
    },
    // --- Gestión de leads (Fase 3) ---
    abrirVincular () {
      if (!this.activa) return
      this.mostrarVincular = true
    },
    nuevoClienteDesdeLead () {
      if (!this.activa) return
      this.prefillTelefono = this.activa.telefono || this.activa.wa_id || ''
      this.mostrarAlta = true
    },
    onVinculado (contacto) {
      if (contacto && this.activa && contacto.id === this.activa.id) {
        this.activa.cliente_id = contacto.cliente_id
        this.activa.cliente = contacto.cliente || null
        this.activa.lead_estado = 'convertido'
        this.activa.archivada = false
      }
      this.cargarConversaciones()
    },
    onClienteCreado (cliente) {
      // El cliente ya fue creado por el wizard; ahora vinculamos la conversación activa.
      if (!cliente || !cliente.id || !this.activa) return
      const contactoId = this.activa.id
      Api.request('POST', 'whatsapp/conversaciones/' + contactoId + '/vincular', { cliente_id: cliente.id })
        .then((resp) => {
          const c = (resp.data && resp.data.data) || null
          this.onVinculado(c)
        })
        .catch((e) => {
          const msg = (e.response && e.response.data && e.response.data.message) || 'El cliente se creó pero no se pudo vincular la conversación.'
          this.mostrarError(msg)
        })
    },
    abrirFichaCliente () {
      // La ficha se edita desde el listado de clientes; llevamos al usuario ahí para completarla.
      this.$router.push('/clientes/listado').catch(() => {})
    },
    onTemplateEnviado (m) {
      if (m && this.activa && !this.mensajes.some((x) => x.id === m.id)) {
        this.mensajes.push(m)
        this.$nextTick(this.scrollAbajo)
      }
      this.cargarConversaciones()
    },
    desvincular () {
      if (!this.activa || this.accionando) return
      this.accionando = true
      Api.request('POST', 'whatsapp/conversaciones/' + this.activa.id + '/desvincular').then(() => {
        this.activa.cliente_id = null
        this.activa.cliente = null
        this.activa.lead_estado = 'nuevo'
        this.accionando = false
        this.cargarConversaciones()
      }).catch((e) => {
        this.accionando = false
        this.mostrarError((e.response && e.response.data && e.response.data.message) || 'No se pudo desvincular.')
      })
    },
    descartar () {
      if (!this.activa || this.accionando) return
      this.accionando = true
      Api.request('POST', 'whatsapp/conversaciones/' + this.activa.id + '/descartar').then(() => {
        this.activa.archivada = true
        this.activa.lead_estado = 'descartado'
        this.accionando = false
        this.cargarConversaciones()
      }).catch((e) => {
        this.accionando = false
        this.mostrarError((e.response && e.response.data && e.response.data.message) || 'No se pudo descartar el lead.')
      })
    },
    reactivar () {
      if (!this.activa || this.accionando) return
      this.accionando = true
      Api.request('POST', 'whatsapp/conversaciones/' + this.activa.id + '/reactivar').then(() => {
        this.activa.archivada = false
        this.activa.lead_estado = this.activa.cliente_id ? 'convertido' : 'nuevo'
        this.accionando = false
        this.cargarConversaciones()
      }).catch((e) => {
        this.accionando = false
        this.mostrarError((e.response && e.response.data && e.response.data.message) || 'No se pudo reactivar el lead.')
      })
    },
    titulo (c) {
      if (c.cliente && c.cliente.nombre_completo) return c.cliente.nombre_completo
      return c.profile_name || c.telefono || c.wa_id
    },
    inicial (c) {
      const t = this.titulo(c) || '?'
      return t.trim().charAt(0).toUpperCase()
    }
  }
}
</script>

<style>
.wa-bandeja .wa-box { min-height: calc(100vh - 180px); }
.wa-bandeja .wa-lista { height: calc(100vh - 260px); overflow-y: auto; }
.wa-bandeja .wa-filtros { margin-top: 8px; width: 100%; display: flex; }
.wa-bandeja .wa-filtros .btn { flex: 1; }
.wa-conv-list { list-style: none; margin: 0; padding: 0; }
.wa-conv { display: flex; align-items: center; padding: 10px 12px; border-bottom: 1px solid #f4f4f4; cursor: pointer; }
.wa-conv:hover { background: #f9f9f9; }
.wa-conv.activa { background: #e8f5e9; }
.wa-avatar { width: 40px; height: 40px; border-radius: 50%; background: #00a65a; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 10px; flex-shrink: 0; }
.wa-conv-info { flex: 1; min-width: 0; position: relative; }
.wa-conv-top { display: flex; justify-content: space-between; }
.wa-nombre { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-time { color: #999; font-size: 11px; flex-shrink: 0; margin-left: 6px; }
.wa-conv-bottom { display: flex; justify-content: space-between; align-items: center; }
.wa-preview { color: #777; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-lead { position: absolute; top: -2px; right: 0; font-size: 9px; }
.wa-col-chat .wa-box { display: flex; flex-direction: column; }
.wa-vacio { margin: auto; padding: 60px 0; }
.wa-vacio .fa { color: #c8e6c9; }
.wa-mensajes { flex: 1; height: calc(100vh - 360px); overflow-y: auto; background: #e5ddd5; }
.wa-msg { display: flex; margin: 6px 0; }
.wa-msg.entrante { justify-content: flex-start; }
.wa-msg.saliente { justify-content: flex-end; }
.wa-burbuja { max-width: 70%; padding: 7px 10px; border-radius: 8px; background: #fff; box-shadow: 0 1px 1px rgba(0,0,0,.1); position: relative; }
.wa-msg.saliente .wa-burbuja { background: #dcf8c6; }
.wa-texto { white-space: pre-wrap; word-break: break-word; }
.wa-caption { display: block; margin-top: 4px; }
.wa-msg-meta { display: block; text-align: right; font-size: 10px; color: #888; margin-top: 2px; }
.wa-media-img { max-width: 240px; max-height: 240px; border-radius: 6px; cursor: pointer; display: block; }
.wa-media-audio { max-width: 240px; display: block; }
.wa-media-video { max-width: 260px; max-height: 260px; border-radius: 6px; display: block; }
.wa-media-doc { display: inline-block; padding: 4px 2px; font-weight: 600; }
.wa-doc-accion { margin-top: 5px; font-size: 11px; }
.wa-compositor { background: #f7f7f7; }
.wa-input-row { display: flex; align-items: flex-end; }
.wa-attach { margin-right: 6px; margin-bottom: 0; cursor: pointer; }
.wa-textarea { resize: none; flex: 1; }
.wa-send { margin-left: 6px; }
.wa-cerrada { font-size: 12px; padding: 4px 0; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.wa-cerrada .btn { flex-shrink: 0; }
.wa-adjunto-chip { display: flex; align-items: center; background: #fff; border: 1px solid #ddd; border-radius: 4px; padding: 4px 8px; margin-bottom: 6px; font-size: 12px; }
.wa-adjunto-nombre { flex: 1; margin: 0 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-adjunto-x { color: #c00; }
.wa-header-acciones .label { vertical-align: middle; }
.wa-header-acciones .btn-xs { margin-left: 4px; vertical-align: middle; }
.wa-header-acciones .wa-lead-acciones { margin-left: 6px; }
.wa-header-acciones .wa-desvincular { padding: 0 4px; color: #999; }
.wa-header-acciones .wa-desvincular:hover { color: #c00; }
.wa-error { background: #fdecea; border: 1px solid #f5c6cb; color: #a94442; border-radius: 4px; padding: 5px 8px; margin-bottom: 6px; font-size: 12px; display: flex; align-items: center; }
.wa-error .wa-error-x { color: #a94442; margin-left: auto; }
</style>
