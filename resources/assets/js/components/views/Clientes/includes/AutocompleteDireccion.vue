<template>
	<div class="autocomplete-direccion">
		<input type="text" :name="name" class="form-control" :value="value" autocomplete="off"
			@input="onInput($event.target.value)"
			@keydown.down.prevent="mover(1)" @keydown.up.prevent="mover(-1)"
			@keydown.enter.prevent="elegirResaltada" @keydown.esc="cerrar"
			@blur="onBlur">
		<ul class="ad-lista" v-show="abierto && sugerencias.length">
			<li v-for="(s, i) in sugerencias" :key="s.id"
				:class="{activa: i === resaltada}"
				@mousedown.prevent="elegir(s)" @mouseenter="resaltada = i">
				<i class="fa fa-map-marker"></i> {{ s.descripcion }}
			</li>
			<li class="ad-powered" v-if="pieFuente"><i class="fa fa-info-circle"></i> {{ pieFuente }}</li>
		</ul>
		<span class="ad-cargando" v-show="cargando"><i class="fa fa-spinner fa-spin"></i></span>
	</div>
</template>
<script>
import Api from '../../../../api'

export default {
  name: 'AutocompleteDireccion',
  props: {
    value: { type: String, default: '' },
    name: { type: String, default: 'direccion' }
  },
  data () {
    return {
      sugerencias: [],
      abierto: false,
      cargando: false,
      resaltada: -1,
      sessionToken: null,
      fuente: null,
      timer: null
    }
  },
  computed: {
    pieFuente () {
      // Credito/aclaracion al pie de la lista, segun el proveedor configurado en el server.
      const m = {
        mock: 'sugerencias de prueba',
        georef: 'Datos: Georef · datos.gob.ar',
        photon: 'Datos: OpenStreetMap'
      }
      return m[this.fuente] || null
    }
  },
  methods: {
    nuevoToken () {
      // Token de sesion de Google (agrupa autocomplete + detalle y se factura como una unidad).
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16)
      })
    },
    onInput (val) {
      this.$emit('input', val) // mantiene el v-model de la direccion con lo tipeado
      if (!this.sessionToken) this.sessionToken = this.nuevoToken()
      if (this.timer) clearTimeout(this.timer)
      const q = (val || '').trim()
      if (q.length < 3) { this.sugerencias = []; this.abierto = false; return }
      this.timer = setTimeout(() => this.buscar(q), 300)
    },
    buscar (q) {
      this.cargando = true
      Api.post('clientes/direcciones/autocomplete', { input: q, session_token: this.sessionToken }).then((resp) => {
        this.cargando = false
        this.sugerencias = resp.data.sugerencias || []
        this.fuente = resp.data.fuente
        this.resaltada = -1
        this.abierto = this.sugerencias.length > 0
      }, () => { this.cargando = false })
    },
    mover (d) {
      if (!this.abierto || !this.sugerencias.length) return
      this.resaltada = (this.resaltada + d + this.sugerencias.length) % this.sugerencias.length
    },
    elegirResaltada () {
      if (this.abierto && this.resaltada >= 0) this.elegir(this.sugerencias[this.resaltada])
    },
    elegir (s) {
      this.abierto = false
      // Georef/Photon ya traen los campos en la sugerencia: se aplican directo, sin segunda llamada.
      if (s.campos) { this.aplicar(s, s.campos); return }
      // Google/mock: segundo paso para resolver el domicilio del lugar elegido.
      this.cargando = true
      Api.post('clientes/direcciones/detalle', { id: s.id, session_token: this.sessionToken }).then((resp) => {
        this.cargando = false
        this.aplicar(s, resp.data.campos || {})
      }, () => { this.cargando = false })
    },
    aplicar (s, campos) {
      // La direccion en el input: la calle+numero si vino, si no la descripcion elegida.
      this.$emit('input', campos.direccion || s.descripcion)
      this.$emit('seleccion', campos)
      this.sessionToken = null // la sesion (Google) termina al elegir
      this.sugerencias = []
      this.abierto = false
    },
    cerrar () { this.abierto = false },
    onBlur () { setTimeout(() => { this.abierto = false }, 150) }
  }
}
</script>
<style scoped>
.autocomplete-direccion { position: relative; }
.autocomplete-direccion .ad-cargando {
	position: absolute; right: 10px; top: 9px; color: #8a99a3;
}
.ad-lista {
	list-style: none; margin: 2px 0 0; padding: 4px; position: absolute; z-index: 1050;
	left: 0; right: 0; background: #fff; border: 1px solid #ccd6dd; border-radius: 6px;
	box-shadow: 0 8px 24px rgba(16, 42, 67, .16); max-height: 240px; overflow-y: auto;
}
.ad-lista li {
	padding: 7px 10px; border-radius: 5px; cursor: pointer; color: #40505c; font-size: 13px;
}
.ad-lista li i { color: #8a99a3; margin-right: 6px; }
.ad-lista li.activa, .ad-lista li:hover { background: #eaf3fb; color: #2a6496; }
.ad-lista li.ad-powered {
	cursor: default; color: #9aa7b0; font-size: 11.5px; border-top: 1px solid #f0f3f5; margin-top: 2px;
}
.ad-lista li.ad-powered:hover { background: transparent; }
</style>
