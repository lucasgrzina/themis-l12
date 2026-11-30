<template>
  <div class="wa-solapa">
    <div v-if="cargando" class="text-center" style="padding:20px;">
      <pulse-loader :loading="true" color="#00a65a"></pulse-loader>
    </div>

    <div v-else-if="!contacto" class="callout callout-default">
      <h4><i class="fa fa-whatsapp"></i> Sin conversación de WhatsApp</h4>
      <p class="text-muted">
        Este cliente todavía no tiene un número de WhatsApp vinculado o no registra mensajes.
        Cuando escriba (o le escriban) desde el número cargado en sus teléfonos, el hilo aparece acá.
      </p>
    </div>

    <template v-else>
      <div class="wa-solapa-header">
        <strong><i class="fa fa-whatsapp text-green"></i> {{ contacto.profile_name || contacto.telefono }}</strong>
        <small class="text-muted">{{ contacto.telefono }}</small>
        <span v-if="contacto.ventana_abierta" class="label label-success pull-right">Ventana 24h abierta</span>
        <span v-else class="label label-default pull-right">Ventana cerrada</span>
      </div>

      <div class="wa-solapa-hilo" ref="hilo">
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
              <div class="wa-doc-accion">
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

      <div class="wa-solapa-compositor" v-can="'whatsapp:U'">
        <div v-if="waError" class="wa-error">
          <i class="fa fa-exclamation-circle"></i> {{ waError }}
          <a href="javascript:void(0)" class="wa-error-x" @click="waError=null"><i class="fa fa-times"></i></a>
        </div>
        <template v-if="contacto.ventana_abierta">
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
        <div v-else class="text-muted wa-cerrada">
          <i class="fa fa-lock"></i>
          Ventana de 24h cerrada. Para escribir hace falta una plantilla aprobada (próxima etapa).
        </div>
      </div>
    </template>
  </div>
</template>

<script>
import Api from '../../../../api'
import whatsappHilo from '../../../../mixins/whatsappHilo'

export default {
  name: 'SolapaWhatsapp',
  mixins: [whatsappHilo],
  props: {
    clienteId: { type: [Number, String], required: true },
    active: { type: Boolean, default: false }
  },
  data () {
    return {
      contacto: null,
      mensajes: [],
      cargando: false,
      texto: '',
      adjunto: null,
      enviando: false,
      _cargado: false,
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
    if (this.active) this.cargar()
    this.suscribir()
  },
  beforeDestroy () {
    if (window.Echo && this._canal) {
      window.Echo.leave('whatsapp.cliente.' + this.clienteId)
    }
  },
  watch: {
    active (val) {
      if (val && !this._cargado) this.cargar()
    }
  },
  methods: {
    cargar () {
      this.cargando = true
      Api.get('whatsapp/cliente/' + this.clienteId).then((resp) => {
        const d = resp.data || {}
        this.contacto = d.contacto || null
        const pag = d.mensajes || {}
        this.mensajes = (pag.data || []).slice().reverse()
        this.cargando = false
        this._cargado = true
        this.$nextTick(this.scrollAbajo)
      }).catch(() => { this.cargando = false })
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
      if (this.enviando || !this.contacto) return
      const texto = this.texto.trim()
      if (!texto && !this.adjunto) return
      this.enviando = true

      let req
      if (this.adjunto) {
        const fd = new FormData()
        fd.append('archivo', this.adjunto)
        if (texto) fd.append('caption', texto)
        req = Api.request('POST', 'whatsapp/conversaciones/' + this.contacto.id + '/enviar-media', fd)
      } else {
        req = Api.request('POST', 'whatsapp/conversaciones/' + this.contacto.id + '/enviar', { texto })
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
      this._canal = window.Echo.private('whatsapp.cliente.' + this.clienteId)
      this._canal.listen('.wa.mensaje', (e) => {
        if (!this.mensajes.some((m) => m.id === e.id)) {
          this.mensajes.push(e)
          this.$nextTick(this.scrollAbajo)
        }
      })
    },
    scrollAbajo () {
      const el = this.$refs.hilo
      if (el) el.scrollTop = el.scrollHeight
    }
  }
}
</script>

<style>
.wa-solapa-header { padding: 6px 0 10px; border-bottom: 1px solid #eee; margin-bottom: 8px; }
.wa-solapa-hilo { height: 360px; overflow-y: auto; background: #e5ddd5; padding: 10px; border-radius: 4px; }
.wa-solapa .wa-msg { display: flex; margin: 6px 0; }
.wa-solapa .wa-msg.entrante { justify-content: flex-start; }
.wa-solapa .wa-msg.saliente { justify-content: flex-end; }
.wa-solapa .wa-burbuja { max-width: 75%; padding: 7px 10px; border-radius: 8px; background: #fff; box-shadow: 0 1px 1px rgba(0,0,0,.1); position: relative; }
.wa-solapa .wa-msg.saliente .wa-burbuja { background: #dcf8c6; }
.wa-solapa .wa-texto { white-space: pre-wrap; word-break: break-word; }
.wa-solapa .wa-caption { display: block; margin-top: 4px; }
.wa-solapa .wa-msg-meta { display: block; text-align: right; font-size: 10px; color: #888; margin-top: 2px; }
.wa-solapa .wa-media-img { max-width: 220px; max-height: 220px; border-radius: 6px; cursor: pointer; display: block; }
.wa-solapa .wa-media-audio { max-width: 220px; display: block; }
.wa-solapa .wa-media-video { max-width: 240px; max-height: 240px; border-radius: 6px; display: block; }
.wa-solapa .wa-media-doc { display: inline-block; padding: 4px 2px; font-weight: 600; }
.wa-solapa .wa-doc-accion { margin-top: 5px; font-size: 11px; }
.wa-solapa-compositor { margin-top: 10px; }
.wa-solapa-compositor .wa-input-row { display: flex; align-items: flex-end; }
.wa-solapa-compositor .wa-attach { margin-right: 6px; margin-bottom: 0; cursor: pointer; }
.wa-solapa-compositor .wa-textarea { resize: none; flex: 1; }
.wa-solapa-compositor .wa-send { margin-left: 6px; }
.wa-solapa-compositor .wa-cerrada { font-size: 12px; padding: 4px 0; }
.wa-solapa-compositor .wa-adjunto-chip { display: flex; align-items: center; background: #fff; border: 1px solid #ddd; border-radius: 4px; padding: 4px 8px; margin-bottom: 6px; font-size: 12px; }
.wa-solapa-compositor .wa-adjunto-nombre { flex: 1; margin: 0 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-solapa-compositor .wa-adjunto-x { color: #c00; }
.wa-solapa-compositor .wa-error { background: #fdecea; border: 1px solid #f5c6cb; color: #a94442; border-radius: 4px; padding: 5px 8px; margin-bottom: 6px; font-size: 12px; display: flex; align-items: center; }
.wa-solapa-compositor .wa-error .wa-error-x { color: #a94442; margin-left: auto; }
</style>
