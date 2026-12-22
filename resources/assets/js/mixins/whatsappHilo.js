import Api from '../api'

// Helpers compartidos por la bandeja de WhatsApp y la solapa WhatsApp del cliente:
// presentacion de mensajes/media y la accion de guardar un adjunto en la solapa Docs.
const TIPOS_MEDIA = ['image', 'audio', 'video', 'document', 'sticker']

export default {
  data () {
    return { waError: null, _waErrTimer: null }
  },
  methods: {
    // Aviso de error no bloqueante (se muestra en el compositor y se autolimpia).
    mostrarError (msg) {
      this.waError = msg
      clearTimeout(this._waErrTimer)
      this._waErrTimer = setTimeout(() => { this.waError = null }, 6000)
    },
    esMediaMsg (m) {
      return TIPOS_MEDIA.indexOf(m.tipo) !== -1
    },
    esImagen (m) {
      return m.tipo === 'image' || m.tipo === 'sticker'
    },
    iconoTipo (tipo) {
      const i = { image: 'fa fa-image', audio: 'fa fa-microphone', video: 'fa fa-video-camera', document: 'fa fa-file', location: 'fa fa-map-marker', sticker: 'fa fa-smile-o' }
      return i[tipo] || 'fa fa-paperclip'
    },
    etiquetaTipo (tipo) {
      const l = { image: 'Imagen', audio: 'Audio', video: 'Video', document: 'Documento', location: 'Ubicación', sticker: 'Sticker' }
      return l[tipo] || tipo
    },
    claseMsg (m) {
      return m.direccion === 'in' ? 'entrante' : 'saliente'
    },
    iconoEstado (estado) {
      if (estado === 'read') return 'fa fa-check-circle text-primary'
      if (estado === 'delivered') return 'fa fa-check-circle-o'
      if (estado === 'failed') return 'fa fa-exclamation-triangle text-red'
      return 'fa fa-check'
    },
    horaCorta (iso) {
      if (!iso) return ''
      const d = new Date(iso)
      if (isNaN(d.getTime())) return ''
      const hoy = new Date()
      return d.toDateString() === hoy.toDateString()
        ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
        : d.toLocaleDateString()
    },
    // Guarda el adjunto del mensaje en la solapa Docs del cliente vinculado.
    guardarDoc (m) {
      if (m._guardando || m.documento_cliente_id) return
      this.$set(m, '_guardando', true)
      Api.request('POST', 'whatsapp/mensajes/' + m.id + '/guardar-doc').then((result) => {
        const d = (result.data && result.data.data) || {}
        const docId = (d.documento && d.documento.id) ||
          (d.mensaje && d.mensaje.documento_cliente_id) ||
          d.documento_cliente_id || true
        this.$set(m, 'documento_cliente_id', docId)
        this.$set(m, '_guardando', false)
      }).catch((e) => {
        this.$set(m, '_guardando', false)
        const msg = (e.response && e.response.data && e.response.data.message) || 'No se pudo guardar el adjunto en Docs.'
        this.mostrarError(msg)
      })
    }
  }
}
