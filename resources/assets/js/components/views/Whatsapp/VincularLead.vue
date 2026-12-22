<template>
<modal v-model="show" class="themis-modal wa-vincular" effect="fade" :backdrop="false">
  <div slot="modal-header" class="modal-header">
    <h4 class="modal-title"><i class="fa fa-link"></i> Vincular a un cliente</h4>
  </div>

  <div slot="modal-body" class="modal-body">
    <p class="text-muted" v-if="contacto">
      Conversación de <strong>{{ contacto.profile_name || contacto.telefono || contacto.wa_id }}</strong>
      <span v-if="contacto.telefono"> ({{ contacto.telefono }})</span>.
    </p>

    <!-- Sugeridos por telefono -->
    <div v-if="sugeridos.length" class="wa-vincular-sug">
      <label class="ar-section-label">Sugeridos por teléfono</label>
      <ul class="wa-cli-list">
        <li v-for="c in sugeridos" :key="'s' + c.id" @click="elegir(c)">
          <div class="wa-cli-nombre">{{ c.nombre_completo }}</div>
          <div class="wa-cli-meta">
            <span v-if="c.cuit"><i class="fa fa-id-card-o"></i> {{ c.cuit }}</span>
            <span v-if="c.telefonos"><i class="fa fa-phone"></i> {{ c.telefonos }}</span>
          </div>
        </li>
      </ul>
    </div>

    <!-- Buscador -->
    <label class="ar-section-label">Buscar cliente</label>
    <div class="input-group input-group-sm">
      <input ref="buscar" v-model="q" @input="buscarDebounced" type="text" class="form-control"
             placeholder="Nombre, CUIT o teléfono...">
      <span class="input-group-addon"><i class="fa fa-search"></i></span>
    </div>

    <pulse-loader v-if="buscando" :loading="true" color="#00a65a" class="wa-vincular-loader"></pulse-loader>
    <p v-else-if="q.length >= 2 && resultados.length === 0" class="text-muted wa-vincular-vacio">
      Sin resultados. Podés crear un cliente nuevo desde el lead.
    </p>
    <ul v-else class="wa-cli-list">
      <li v-for="c in resultados" :key="c.id" @click="elegir(c)">
        <div class="wa-cli-nombre">{{ c.nombre_completo }}</div>
        <div class="wa-cli-meta">
          <span v-if="c.cuit"><i class="fa fa-id-card-o"></i> {{ c.cuit }}</span>
          <span v-if="c.telefonos"><i class="fa fa-phone"></i> {{ c.telefonos }}</span>
        </div>
      </li>
    </ul>

    <div v-if="error" class="alert alert-danger wa-vincular-error">{{ error }}</div>
  </div>

  <div slot="modal-footer" class="modal-footer">
    <button type="button" class="btn btn-default pull-left" @click="show = false" :disabled="vinculando">Cancelar</button>
    <span v-if="vinculando" class="text-muted"><i class="fa fa-spinner fa-spin"></i> Vinculando...</span>
  </div>
</modal>
</template>

<script>
import { modal } from 'vue-strap'
import Api from '../../../api'

export default {
  name: 'WhatsappVincularLead',
  components: { modal },
  props: {
    value: { type: Boolean, default: false },
    contacto: { type: Object, default: null }
  },
  data () {
    return {
      q: '',
      resultados: [],
      sugeridos: [],
      buscando: false,
      vinculando: false,
      error: null,
      _debounce: null
    }
  },
  computed: {
    show: {
      get () { return this.value },
      set (v) { this.$emit('input', v) }
    }
  },
  watch: {
    value (open) {
      if (open) {
        this.q = ''
        this.resultados = []
        this.sugeridos = []
        this.error = null
        this.cargarSugeridos()
        this.$nextTick(() => { if (this.$refs.buscar) this.$refs.buscar.focus() })
      }
    }
  },
  methods: {
    cargarSugeridos () {
      if (!this.contacto) return
      Api.get('whatsapp/conversaciones/' + this.contacto.id + '/candidatos').then((resp) => {
        this.sugeridos = resp.data || []
      }).catch(() => { this.sugeridos = [] })
    },
    buscarDebounced () {
      clearTimeout(this._debounce)
      this._debounce = setTimeout(this.buscar, 350)
    },
    buscar () {
      const q = this.q.trim()
      if (q.length < 2) { this.resultados = []; this.buscando = false; return }
      this.buscando = true
      Api.get('whatsapp/clientes/buscar?q=' + encodeURIComponent(q)).then((resp) => {
        this.resultados = resp.data || []
        this.buscando = false
      }).catch(() => { this.buscando = false })
    },
    elegir (c) {
      if (this.vinculando) return
      this.vinculando = true
      this.error = null
      Api.request('POST', 'whatsapp/conversaciones/' + this.contacto.id + '/vincular', { cliente_id: c.id }).then((resp) => {
        this.vinculando = false
        this.show = false
        this.$emit('vinculado', (resp.data && resp.data.data) || null)
      }).catch((e) => {
        this.vinculando = false
        this.error = (e.response && e.response.data && e.response.data.message) || 'No se pudo vincular el cliente.'
      })
    }
  }
}
</script>

<style>
.wa-vincular .ar-section-label { display: block; margin: 14px 0 6px; font-weight: 600; }
.wa-cli-list { list-style: none; margin: 6px 0 0; padding: 0; max-height: 220px; overflow-y: auto; border: 1px solid #f0f0f0; border-radius: 4px; }
.wa-cli-list li { padding: 8px 10px; border-bottom: 1px solid #f4f4f4; cursor: pointer; }
.wa-cli-list li:last-child { border-bottom: 0; }
.wa-cli-list li:hover { background: #e8f5e9; }
.wa-cli-nombre { font-weight: 600; }
.wa-cli-meta { font-size: 12px; color: #777; }
.wa-cli-meta span { margin-right: 12px; }
.wa-vincular-loader { text-align: center; padding: 10px; }
.wa-vincular-vacio { padding: 10px; }
.wa-vincular-error { margin-top: 12px; }
.wa-vincular-sug { background: #f9fff9; border: 1px solid #e0f0e0; border-radius: 4px; padding: 8px 10px; margin-bottom: 10px; }
.wa-vincular-sug .ar-section-label { margin-top: 0; }
</style>
