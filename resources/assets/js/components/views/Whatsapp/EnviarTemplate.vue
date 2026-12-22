<template>
<modal v-model="show" class="themis-modal wa-template" effect="fade" :backdrop="false">
  <div slot="modal-header" class="modal-header">
    <h4 class="modal-title"><i class="fa fa-commenting-o"></i> {{ tituloModal }}</h4>
  </div>

  <div slot="modal-body" class="modal-body">
    <p class="text-muted" v-if="destino">
      Para <strong>{{ destino }}</strong>.
      Las plantillas aprobadas se pueden enviar aunque la ventana de 24h esté cerrada.
    </p>

    <pulse-loader v-if="cargando" :loading="true" color="#00a65a" class="wa-template-loader"></pulse-loader>

    <!-- Modo evento: no hay plantilla mapeada al evento -->
    <div v-else-if="modoEvento && !seleccionada" class="callout callout-warning">
      <p>No hay una plantilla aprobada asociada a este evento.</p>
      <p class="text-muted" style="margin:0;">Mapeá una en <strong>Plantillas WA</strong> (columna Evento).</p>
    </div>

    <!-- Modo plantilla: no hay plantillas aprobadas -->
    <div v-else-if="!modoEvento && templates.length === 0" class="callout callout-warning">
      <p>No hay plantillas aprobadas disponibles.</p>
      <p class="text-muted" style="margin:0;">Un administrador puede sincronizarlas con <code>php artisan whatsapp:sync-templates</code>.</p>
    </div>

    <template v-else>
      <div v-if="!modoEvento" class="form-group">
        <label>Plantilla</label>
        <select class="form-control" v-model="templateId" @change="onCambioTemplate">
          <option :value="null" disabled>Elegí una plantilla...</option>
          <option v-for="t in templates" :key="t.id" :value="t.id">
            {{ t.meta_name }} <template v-if="t.categoria">({{ t.categoria }})</template> · {{ t.idioma }}
          </option>
        </select>
      </div>
      <p v-else-if="seleccionada" class="text-muted wa-template-evento">
        Plantilla asociada: <strong>{{ seleccionada.meta_name }}</strong> · {{ seleccionada.idioma }}
      </p>

      <template v-if="seleccionada">
        <div v-if="seleccionada.variables.length" class="wa-template-vars">
          <label class="ar-section-label">Variables</label>
          <div class="form-group" v-for="v in seleccionada.variables" :key="v">
            <label class="wa-template-varlabel">{{ rotuloVar(v) }}</label>
            <input type="text" class="form-control input-sm" v-model="valores[v]" :placeholder="'Valor para ' + v">
          </div>
        </div>

        <label class="ar-section-label">Vista previa</label>
        <div class="wa-template-preview">{{ preview }}</div>
      </template>

      <div v-if="error" class="alert alert-danger wa-template-error">{{ error }}</div>
    </template>
  </div>

  <div slot="modal-footer" class="modal-footer">
    <button type="button" class="btn btn-default pull-left" @click="show = false" :disabled="enviando">Cancelar</button>
    <button type="button" class="btn btn-success" :disabled="!puedeEnviar || enviando" @click="enviar">
      <i :class="enviando ? 'fa fa-spinner fa-spin' : 'fa fa-paper-plane'"></i> Enviar
    </button>
  </div>
</modal>
</template>

<script>
import { modal } from 'vue-strap'
import Api from '../../../api'

export default {
  name: 'WhatsappEnviarTemplate',
  components: { modal },
  props: {
    value: { type: Boolean, default: false },
    // Enviar a una conversación existente (bandeja/solapa con hilo)...
    contacto: { type: Object, default: null },
    // ...o avisar a un cliente aunque no tenga conversación (usa el teléfono de su ficha).
    clienteId: { type: [Number, String], default: null },
    nombreDestino: { type: String, default: '' },
    // Modo evento: en vez del selector, usa la plantilla MAPEADA a este evento de Themis
    // (bienvenida, aviso_general, ...) y envía por whatsapp/clientes/{id}/avisar-evento.
    evento: { type: String, default: null }
  },
  data () {
    return {
      templates: [],
      templateId: null,
      eventoData: null,
      valores: {},
      cargando: false,
      enviando: false,
      error: null,
      _cargado: false
    }
  },
  computed: {
    show: {
      get () { return this.value },
      set (v) { this.$emit('input', v) }
    },
    modoEvento () {
      return !!this.evento
    },
    tituloModal () {
      if (this.modoEvento) return (this.eventoData && this.eventoData.label) || 'Enviar aviso'
      return 'Enviar plantilla'
    },
    destino () {
      if (this.contacto) return this.contacto.profile_name || this.contacto.telefono || this.contacto.wa_id
      return this.nombreDestino || null
    },
    seleccionada () {
      if (this.modoEvento) return (this.eventoData && this.eventoData.template) || null
      return this.templates.find(t => t.id === this.templateId) || null
    },
    preview () {
      if (!this.seleccionada) return ''
      return (this.seleccionada.cuerpo || '').replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g, (m, k) => {
        return this.valores[k] && this.valores[k].trim() !== '' ? this.valores[k] : m
      })
    },
    puedeEnviar () {
      if (!this.seleccionada) return false
      return this.seleccionada.variables.every(v => this.valores[v] && this.valores[v].trim() !== '')
    }
  },
  watch: {
    value (open) {
      if (open) {
        this.templateId = null
        this.eventoData = null
        this.valores = {}
        this.error = null
        if (this.modoEvento) this.cargarEventos()
        else this.cargarTemplates()
      }
    }
  },
  methods: {
    cargarTemplates () {
      if (this._cargado) return
      this.cargando = true
      Api.get('whatsapp/templates').then((resp) => {
        this.templates = resp.data || []
        this.cargando = false
        this._cargado = true
      }).catch(() => { this.cargando = false })
    },
    cargarEventos () {
      // Se recarga en cada apertura: el mapeo evento->plantilla puede cambiar.
      this.cargando = true
      Api.get('whatsapp/eventos').then((resp) => {
        const items = resp.data || []
        this.eventoData = items.find(e => e.evento === this.evento) || null
        const nuevos = {}
        if (this.eventoData && this.eventoData.template) {
          (this.eventoData.template.variables || []).forEach(v => { nuevos[v] = '' })
        }
        this.valores = nuevos
        this.cargando = false
      }).catch(() => { this.cargando = false })
    },
    rotuloVar (v) {
      return '{{' + v + '}}'
    },
    onCambioTemplate () {
      const nuevos = {}
      if (this.seleccionada) {
        this.seleccionada.variables.forEach(v => { nuevos[v] = '' })
      }
      this.valores = nuevos
      this.error = null
    },
    enviar () {
      if (!this.puedeEnviar || this.enviando) return

      let url = null
      let payload = {}
      if (this.modoEvento) {
        if (!this.clienteId) return
        url = 'whatsapp/clientes/' + this.clienteId + '/avisar-evento'
        payload = { evento: this.evento, variables: this.valores }
      } else {
        url = this.contacto
          ? 'whatsapp/conversaciones/' + this.contacto.id + '/enviar-template'
          : (this.clienteId ? 'whatsapp/clientes/' + this.clienteId + '/avisar' : null)
        payload = { template_id: this.templateId, variables: this.valores }
      }
      if (!url) return

      this.enviando = true
      this.error = null
      Api.request('POST', url, payload).then((resp) => {
        this.enviando = false
        this.show = false
        this.$emit('enviado', (resp.data && resp.data.data) || null)
      }).catch((e) => {
        this.enviando = false
        this.error = (e.response && e.response.data && e.response.data.message) || 'No se pudo enviar.'
      })
    }
  }
}
</script>

<style>
.wa-template .ar-section-label { display: block; margin: 14px 0 6px; font-weight: 600; }
.wa-template-loader { text-align: center; padding: 16px; }
.wa-template-varlabel { font-weight: 600; font-family: monospace; color: #00733e; }
.wa-template-preview { background: #dcf8c6; border-radius: 8px; padding: 10px 12px; white-space: pre-wrap; word-break: break-word; border: 1px solid #c5ebb0; }
.wa-template-evento { margin-bottom: 4px; }
.wa-template-error { margin-top: 12px; }
</style>
