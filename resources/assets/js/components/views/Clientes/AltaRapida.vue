<template>
<modal v-model="show" class="themis-modal alta-rapida" effect="fade" :backdrop="false" large>
  <div slot="modal-header" class="modal-header">
    <h4 class="modal-title">Alta rápida de cliente</h4>
    <ul class="ar-steps" v-if="step <= 4">
      <li v-for="(s, i) in steps" :key="i" :class="{active: step === i + 1, done: step > i + 1}">
        <span class="ar-badge"><i class="fa fa-check" v-if="step > i + 1"></i><template v-else>{{ i + 1 }}</template></span>{{ s }}
      </li>
    </ul>
  </div>

  <div slot="modal-body" class="modal-body" v-if="show">
    <div class="alert alert-danger" v-if="errores.length">
      <div v-for="(e, i) in errores" :key="i">{{ e }}</div>
    </div>

    <!-- 1. Cliente (misma ficha que la carga normal) -->
    <div v-show="step === 1">
      <div class="ar-personeria" style="margin-bottom:16px;">
        <label class="ar-seg"><input type="radio" value="H" v-model="cliente.personeria"><i class="fa fa-user"></i> Persona humana</label>
        <label class="ar-seg"><input type="radio" value="J" v-model="cliente.personeria"><i class="fa fa-building-o"></i> Persona jurídica</label>
      </div>
      <campos-generales ref="campos" :selectedItem="cliente" :info="infoFicha"></campos-generales>
    </div>

    <!-- 2. Observación y aviso -->
    <div v-show="step === 2">
      <div class="form-group">
        <label>Observación inicial <small class="text-muted">(opcional, queda en Movimientos)</small></label>
        <textarea class="form-control" rows="3" v-model="form.observacion"></textarea>
      </div>

      <label class="ar-section-label">Destinatarios del aviso y del e-mail <small class="text-muted">(opcional; se crea un aviso y un mail por destinatario)</small></label>
      <div class="ar-dest">
        <div class="ar-areas">
          <span class="text-muted">Agregar todos los de un área:</span>
          <button type="button" class="btn btn-xs btn-default" v-for="a in info.areas" :key="a.id" @click="agregarArea(a)">
            <i class="fa fa-plus"></i> {{ a.nombre }}
          </button>
        </div>
        <input type="text" class="form-control input-sm" v-model="filtroUsuarios" placeholder="Buscar usuario…">
        <ul class="ar-lista">
          <li v-for="u in usuariosFiltrados" :key="u.id">
            <label><input type="checkbox" :value="u.id" v-model="form.destinatarios"> {{ u.name }}</label>
          </li>
          <li v-if="usuariosFiltrados.length === 0" class="text-muted">Sin resultados</li>
        </ul>
        <div class="text-muted">
          {{ form.destinatarios.length }} seleccionado(s)
          <a href="#" @click.prevent="form.destinatarios = []" v-if="form.destinatarios.length">· quitar todos</a>
        </div>
      </div>

      <div v-if="form.destinatarios.length" style="margin-top:12px;">
        <div class="row">
          <div class="form-group col-sm-7">
            <label>Motivo del aviso</label>
            <select class="form-control" v-model="form.motivo">
              <option :value="null"></option>
              <option v-for="o in info.motivos" :key="o.id" :value="o.nombre">{{ o.nombre }}</option>
              <option :value="OTRO">Otro…</option>
            </select>
            <input v-if="form.motivo === OTRO" type="text" class="form-control ar-otro" v-model="form.motivoOtro" placeholder="Escriba el motivo">
          </div>
          <div class="form-group col-sm-5">
            <label>Fecha y hora del aviso</label>
            <datetime v-model="form.fecha_aviso"
                      input-class="form-control"
                      type="datetime" zone="America/Buenos_Aires" value-zone="America/Buenos_Aires"
                      :minute-step="30"></datetime>
          </div>
        </div>
      </div>
    </div>

    <!-- 3. Adjuntos -->
    <div v-show="step === 3">
      <p class="text-muted">
        Los archivos se guardan en la solapa <strong>Docs</strong> del cliente y se envían adjuntos por e-mail a los destinatarios.
        Máximo {{ limites.max_adjuntos }} archivos y {{ limites.max_adjuntos_mb }} MB en total.
      </p>
      <file-upload
        ref="upload"
        v-model="files"
        :multiple="true"
        :maximum="limites.max_adjuntos"
        :size="limites.max_adjuntos_mb * 1024 * 1024"
        :post-action="urlUploads"
        @input-file="inputFile"
        class="btn btn-primary">
        <i class="fa fa-paperclip"></i> Seleccionar archivos
      </file-upload>

      <table class="table table-striped" style="margin-top:15px;" v-if="adjuntos.length || subiendo.length">
        <thead><tr><th>Archivo</th><th style="width:40%">Tipo de documento</th><th style="width:60px"></th></tr></thead>
        <tbody>
          <tr v-for="f in subiendo" :key="'u' + f.id">
            <td colspan="2">{{ f.name }} <span class="text-muted" v-if="!f.error">— subiendo {{ f.progress }}%</span><span class="text-red" v-else>— {{ f.error }}</span></td>
            <td></td>
          </tr>
          <tr v-for="(a, i) in adjuntos" :key="'a' + i">
            <td>{{ a.nombre_real }} <small class="text-muted">({{ tamanio(a.size) }})</small></td>
            <td>
              <select class="form-control input-sm" v-model="a.tipo">
                <option :value="null">Seleccione…</option>
                <option v-for="o in info.tipos_documento" :key="o.id" :value="o.nombre">{{ o.nombre }}</option>
                <option :value="OTRO">Otro…</option>
              </select>
              <input v-if="a.tipo === OTRO" type="text" class="form-control input-sm ar-otro" v-model="a.tipoOtro" placeholder="Nombre del documento" maxlength="150">
            </td>
            <td class="text-right"><button type="button" class="btn btn-xs btn-default" @click="quitarAdjunto(i)" title="Quitar"><i class="fa fa-trash"></i></button></td>
          </tr>
        </tbody>
      </table>
      <div class="text-muted" v-if="adjuntos.length">Total: {{ tamanio(totalBytes) }}</div>
    </div>

    <!-- 4. Confirmación -->
    <div v-show="step === 4">
      <dl class="dl-horizontal ar-resumen">
        <dt>Cliente</dt><dd>{{ cliente.nombre_completo }} <span class="label" :class="cliente.personeria === 'J' ? 'bg-red' : 'bg-yellow'">{{ cliente.personeria === 'J' ? 'Jurídica' : 'Humana' }}</span></dd>
        <dt>CUIT/CUIL</dt><dd>{{ cliente.cuit || '—' }}</dd>
        <dt>Entrevista</dt><dd>{{ cliente.fecha_entrevista }}</dd>
        <dt>Teléfonos</dt><dd><div v-for="(t, i) in telefonosValidos" :key="'t' + i">{{ t.val }} <small class="text-muted" v-if="t.desc">({{ t.desc }})</small></div><span v-if="!telefonosValidos.length">—</span></dd>
        <dt>E-mails</dt><dd><div v-for="(m, i) in emailsValidos" :key="'m' + i">{{ m.val }}</div><span v-if="!emailsValidos.length">—</span></dd>
        <dt>Observación</dt><dd>{{ form.observacion || '—' }}</dd>
        <dt>Avisos / mails</dt>
        <dd v-if="form.destinatarios.length">{{ form.destinatarios.length }} destinatario(s): {{ nombresDestinatarios }}<br><small class="text-muted">Motivo: {{ motivoTexto }} · {{ form.fecha_aviso | fechaCorta }}</small></dd>
        <dd v-else>— (sin destinatarios: no se crean avisos ni se envían mails)</dd>
        <dt>Documentos</dt><dd>{{ adjuntos.length ? adjuntos.length + ' archivo(s), ' + tamanio(totalBytes) : '—' }}</dd>
      </dl>
      <p class="text-muted" v-if="form.destinatarios.length === 0 && adjuntos.length">Los documentos se guardan en Docs, pero no se enviarán por e-mail porque no hay destinatarios.</p>
    </div>

    <!-- 5. Resultado -->
    <div v-if="step === 5 && resultado">
      <div class="alert alert-success">
        <strong>Cliente creado.</strong> {{ resultado.nombre_completo }} (ID {{ resultado.id }}).
      </div>
      <ul>
        <li>{{ resultado.alta_rapida.avisos }} aviso(s) creado(s).</li>
        <li>{{ resultado.alta_rapida.documentos }} documento(s) guardado(s) en Docs.</li>
        <li v-if="!resultado.alta_rapida.mails.habilitado">Envío de mails deshabilitado en este entorno.</li>
        <li v-else>{{ resultado.alta_rapida.mails.enviados }} mail(s) enviado(s)<span v-if="resultado.alta_rapida.mails.fallidos > 0"> — <strong class="text-red">{{ resultado.alta_rapida.mails.fallidos }} fallaron</strong> (ver log)</span>.</li>
      </ul>
    </div>
  </div>

  <div slot="modal-footer" class="modal-footer">
    <template v-if="step <= 4">
      <button type="button" class="btn btn-default pull-left" @click="cerrar" :disabled="guardando">Cancelar</button>
      <button type="button" class="btn btn-default" v-if="step > 1" @click="anterior" :disabled="guardando">&laquo; Anterior</button>
      <button type="button" class="btn btn-primary" v-if="step < 4" @click="siguiente" :disabled="subiendo.length > 0">Siguiente &raquo;</button>
      <button type="button" class="btn btn-success" v-if="step === 4" @click="confirmar" :disabled="guardando">
        <i class="fa" :class="guardando ? 'fa-spinner fa-spin' : 'fa-check'"></i> Confirmar alta
      </button>
    </template>
    <template v-else>
      <button type="button" class="btn btn-default" @click="cerrar">Cerrar</button>
      <button type="button" class="btn btn-primary" @click="abrirFicha">Abrir ficha para completar</button>
    </template>
  </div>
</modal>
</template>

<script>
import moment from 'moment'
import { modal } from 'vue-strap'
import FileUpload from 'vue-upload-component'
import config from '../../../config'
import Api from '../../../api'
import CamposGenerales from './includes/CamposGenerales'

const OTRO = '__otro__'

export default {
  name: 'AltaRapidaCliente',
  components: { modal, FileUpload, CamposGenerales },
  props: {
    value: { type: Boolean, default: false },
    // Telefono a precargar en el primer contacto (ej: al crear un cliente desde un lead de WhatsApp).
    prefillTelefono: { type: String, default: '' }
  },
  data () {
    return {
      OTRO,
      steps: ['Cliente', 'Observación y aviso', 'Documentos', 'Confirmar'],
      step: 1,
      // Combos del wizard (areas/usuarios/motivos/tipos de documento) via endpoint alta-rapida.
      info: { areas: [], usuarios: [], motivos: [], tipos_documento: [] },
      // Combos de la ficha (los mismos que la carga normal: paises, provincias, nacionalidad, etc.).
      infoFicha: this.infoFichaVacia(),
      limites: { max_adjuntos: 10, max_adjuntos_mb: 20 },
      urlUploads: config.serverURI.concat('upload/docs'),
      cliente: this.nuevoCliente(),
      form: this.nuevoForm(),
      files: [],
      adjuntos: [],
      filtroUsuarios: '',
      errores: [],
      guardando: false,
      resultado: null,
      cargado: false
    }
  },
  computed: {
    show: {
      get () { return this.value },
      set (v) { this.$emit('input', v) }
    },
    subiendo () {
      return this.files.filter(f => !f.success)
    },
    totalBytes () {
      return this.adjuntos.reduce((t, a) => t + (a.size || 0), 0)
    },
    usuariosFiltrados () {
      const q = this.filtroUsuarios.trim().toLowerCase()
      return this.info.usuarios.filter(u => !q || u.name.toLowerCase().indexOf(q) !== -1)
    },
    telefonosValidos () {
      return (this.cliente.telefonos || []).filter(t => t && t.val && String(t.val).trim() !== '')
    },
    emailsValidos () {
      return (this.cliente.emails || []).filter(m => m && m.val && String(m.val).trim() !== '')
    },
    nombresDestinatarios () {
      return this.info.usuarios.filter(u => this.form.destinatarios.indexOf(u.id) !== -1).map(u => u.name).join(', ')
    },
    motivoTexto () {
      return this.form.motivo === OTRO ? (this.form.motivoOtro || '').trim() : this.form.motivo
    }
  },
  filters: {
    fechaCorta (v) {
      return v ? moment(v).format('DD/MM/YYYY HH:mm') : ''
    }
  },
  watch: {
    value (open) {
      if (open) {
        this.reset()
        this.cargarCombos()
      }
    }
  },
  methods: {
    infoFichaVacia () {
      return {
        sexo: [], tipo_doc: [], nacionalidad: [], estado_civil: [], paises: [], provincias: [],
        categorias: [], empresas_referencia: [], tipos_aporte: [], tipos_soc: [], cond_iva: [],
        libros_estudio: []
      }
    },
    nuevoCliente () {
      return {
        id: 0,
        personeria: 'H',
        nombre_completo: '',
        cuit: '',
        sexo: '',
        tipo_doc_id: '',
        nro_doc: '',
        nacionalidad: '',
        fecha_nac: '',
        fecha_ing_pais: '',
        pais_id: '',
        provincia_id: '',
        localidad: '',
        cp: '',
        direccion: '',
        clp_extranjero: '',
        estado_civil: '',
        nombre_conyuge: '',
        apellido_conyuge: '',
        tipo_doc_conyuge_id: '',
        nro_doc_conyuge: '',
        email_conyuge: '',
        telefono_conyuge: '',
        fecha_casamiento: '',
        fecha_enviudez: '',
        hijos_comun: '',
        anios_convivencia: '',
        categoria: 'P',
        empresa_referencia_id: null,
        tipo_aporte_id: null,
        tipo_sociedad_id: '',
        cond_iva_id: '',
        libros_estudio: '',
        nombre_rep_legal: '',
        sede_social: '',
        directorio: '',
        fecha_vto_directorio: '',
        dom_fiscal: '',
        actividad: '',
        facultades: '',
        ubicacion_carpeta: '',
        nro_correlativo: '',
        clave_seguridad_social: '',
        clave_fiscal: '',
        fecha_entrevista: moment().format('DD/MM/YYYY'),
        telefonos: [],
        emails: []
      }
    },
    nuevoForm () {
      return {
        observacion: '',
        destinatarios: [],
        motivo: null,
        motivoOtro: '',
        fecha_aviso: moment().toISOString()
      }
    },
    reset () {
      this.step = 1
      this.cliente = this.nuevoCliente()
      this.form = this.nuevoForm()
      if (this.prefillTelefono) {
        this.cliente.telefonos.push({ val: this.prefillTelefono, desc: 'Celular' })
      }
      this.files = []
      this.adjuntos = []
      this.filtroUsuarios = ''
      this.errores = []
      this.guardando = false
      this.resultado = null
    },
    cargarCombos () {
      if (this.cargado) return
      Promise.all([
        Api.combos('alta-rapida'),
        Api.combos('am-cliente')
      ]).then(([ar, ficha]) => {
        this.info = ar.data
        this.limites = ar.data.limites || this.limites
        this.infoFicha = ficha.data
        this.cargado = true
      })
    },
    agregarArea (area) {
      this.info.usuarios.forEach(u => {
        if (u.area_ids.indexOf(area.id) !== -1 && this.form.destinatarios.indexOf(u.id) === -1) {
          this.form.destinatarios.push(u.id)
        }
      })
    },
    tamanio (bytes) {
      if (!bytes) return '0 KB'
      return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'
    },
    inputFile (newFile, oldFile) {
      // Subida automática al elegir los archivos
      if (newFile && !oldFile && !this.$refs.upload.active) {
        this.$refs.upload.active = true
      }
      if (newFile && oldFile && newFile.success && !oldFile.success) {
        const total = this.totalBytes + (newFile.size || 0)
        if (this.adjuntos.length >= this.limites.max_adjuntos || total > this.limites.max_adjuntos_mb * 1048576) {
          this.errores = ['No se puede adjuntar "' + newFile.name + '": supera el límite de archivos o de tamaño total.']
        } else {
          this.errores = []
          this.adjuntos.push({
            nombre_archivo: newFile.response.data.doc,
            nombre_real: newFile.name,
            size: newFile.size,
            tipo: null,
            tipoOtro: ''
          })
        }
        this.$nextTick(() => { this.$refs.upload.remove(newFile) })
      }
      if (newFile && newFile.error) {
        this.errores = ['No se pudo subir "' + newFile.name + '" (' + newFile.error + ').']
      }
    },
    quitarAdjunto (i) {
      this.adjuntos.splice(i, 1)
    },
    // Validacion de los pasos 2 y 3 (el paso 1 lo valida CamposGenerales via $refs.campos.validar()).
    validarPaso (n) {
      const e = []
      const f = this.form
      if (n === 2 && f.destinatarios.length) {
        if (!f.motivo) e.push('Seleccione el motivo del aviso.')
        if (f.motivo === OTRO && !(f.motivoOtro || '').trim()) e.push('Escriba el motivo del aviso.')
        if (!f.fecha_aviso) e.push('Ingrese la fecha del aviso.')
      }
      if (n === 3) {
        this.adjuntos.forEach(a => {
          if (!a.tipo) e.push('Seleccione el tipo de documento de "' + a.nombre_real + '".')
          if (a.tipo === OTRO && !(a.tipoOtro || '').trim()) e.push('Escriba el nombre del documento "' + a.nombre_real + '".')
        })
      }
      this.errores = e
      return e.length === 0
    },
    siguiente () {
      if (this.step === 1) {
        this.$refs.campos.validar().then((errores) => {
          this.errores = errores
          if (errores.length === 0) this.step++
        })
        return
      }
      if (this.validarPaso(this.step)) {
        this.step++
      }
    },
    anterior () {
      this.errores = []
      this.step--
    },
    payload () {
      const limpiar = (arr) => (arr || []).filter(x => x && x.val && String(x.val).trim() !== '')
                                          .map(x => ({ val: String(x.val).trim(), desc: x.desc || null }))
      const cliente = Object.assign({}, this.cliente, {
        telefonos: limpiar(this.cliente.telefonos),
        emails: limpiar(this.cliente.emails)
      })
      return {
        cliente,
        observacion: this.form.observacion.trim(),
        destinatarios: this.form.destinatarios,
        aviso: { motivo: this.motivoTexto, fecha: this.form.fecha_aviso },
        documentos: this.adjuntos.map(a => ({
          nombre: a.tipo === OTRO ? a.tipoOtro.trim() : a.tipo,
          nombre_archivo: a.nombre_archivo,
          nombre_real: a.nombre_real
        }))
      }
    },
    confirmar () {
      this.$refs.campos.validar().then((errores) => {
        if (errores.length) {
          this.errores = errores
          this.step = 1
          return
        }
        for (let n = 2; n <= 3; n++) {
          if (!this.validarPaso(n)) {
            this.step = n
            return
          }
        }
        this.guardando = true
        this.errores = []
        Api.request('POST', 'clientes/alta-rapida', this.payload()).then((resp) => {
          this.guardando = false
          this.resultado = resp.data.data
          this.step = 5
          this.$emit('created', this.resultado)
        }, (err) => {
          this.guardando = false
          this.errores = [(err && err.message) || 'No se pudo completar el alta.']
          this.step = 1
        })
      })
    },
    cerrar () {
      if (this.guardando) return
      this.show = false
    },
    abrirFicha () {
      const data = this.resultado
      this.show = false
      this.$emit('open', data)
    }
  }
}
</script>

<style>
/* ============================================================
   Alta rápida de cliente — refresh visual (2026-11)
   Respeta la paleta del sistema (primario #337ab7 / AdminLTE).
   ============================================================ */
.alta-rapida .modal-content {
  border-radius: 10px;
  border-top: none !important;
  box-shadow: 0 16px 56px rgba(16, 42, 67, .24);
  overflow: hidden;
}

/* --- Header + stepper --- */
.alta-rapida .modal-header {
  padding: 16px 22px !important;
  background: linear-gradient(135deg, #3b86c4 0%, #2f6ea5 100%) !important;
  border-bottom: none !important;
}
.alta-rapida .modal-header .modal-title { font-size: 16px !important; font-weight: 600; letter-spacing: .2px; }

.alta-rapida .ar-steps {
  list-style: none; margin: 16px 0 2px; padding: 0;
  display: flex; align-items: center; flex-wrap: wrap;
}
.alta-rapida .ar-steps li {
  display: flex; align-items: center;
  color: rgba(255, 255, 255, .62); font-size: 13px; font-weight: 500;
}
.alta-rapida .ar-steps li.active { color: #fff; font-weight: 600; }
.alta-rapida .ar-steps li.done { color: rgba(255, 255, 255, .92); }
.alta-rapida .ar-steps li::after {
  content: ''; width: 22px; height: 2px; margin: 0 10px;
  background: rgba(255, 255, 255, .28); border-radius: 2px;
}
.alta-rapida .ar-steps li:last-child::after { display: none; }
.alta-rapida .ar-badge {
  display: inline-flex; align-items: center; justify-content: center;
  width: 24px; height: 24px; margin-right: 8px; border-radius: 50%;
  background: rgba(255, 255, 255, .22); color: #fff;
  font-size: 12px; font-weight: 600; transition: all .2s ease;
}
.alta-rapida .ar-steps li.active .ar-badge {
  background: #fff; color: #2f6ea5; box-shadow: 0 0 0 4px rgba(255, 255, 255, .18);
}
.alta-rapida .ar-steps li.done .ar-badge { background: rgba(255, 255, 255, .95); color: #2f6ea5; }

/* --- Cuerpo --- */
.alta-rapida .modal-body { padding: 24px 22px; max-height: 70vh; overflow-y: auto; }
.alta-rapida .modal-body .alert-danger { border-radius: 8px; border: 1px solid #f1c7bc; }

/* Etiquetas de sección */
.alta-rapida .ar-section-label {
  display: block; font-size: 12.5px; font-weight: 600;
  color: #41505c; margin-bottom: 6px; letter-spacing: .2px; margin-top: 4px;
}
.alta-rapida .ar-section-label small { font-weight: 500; color: #97a3ac; }

/* Personería — control segmentado */
.alta-rapida .ar-personeria { display: inline-flex; gap: 10px; flex-wrap: wrap; }
.alta-rapida .ar-seg {
  display: inline-flex; align-items: center; gap: 8px;
  margin: 0; padding: 10px 18px; font-weight: 500; color: #54636e;
  border: 1px solid #ccd6dd; border-radius: 9px; background: #fff;
  cursor: pointer; transition: all .15s ease;
}
.alta-rapida .ar-seg i { color: #8a99a3; transition: color .15s ease; }
.alta-rapida .ar-seg input { position: absolute; opacity: 0; width: 0; height: 0; }
.alta-rapida .ar-seg:hover { border-color: #9fb6c6; }
.alta-rapida .ar-seg:has(input:checked) {
  border-color: #337ab7; background: #eaf3fb; color: #2a6496;
  font-weight: 600; box-shadow: inset 0 0 0 1px #337ab7;
}
.alta-rapida .ar-seg:has(input:checked) i { color: #337ab7; }
.alta-rapida .ar-seg:has(input:focus-visible) { box-shadow: 0 0 0 3px rgba(51, 122, 183, .22); }

.alta-rapida .ar-otro { margin-top: 8px; }

/* Destinatarios */
.alta-rapida .ar-dest {
  border: 1px solid #e0e7ec; border-radius: 9px; padding: 14px; background: #fafbfc;
}
.alta-rapida .ar-areas { margin-bottom: 10px; }
.alta-rapida .ar-areas .text-muted { display: inline-block; margin-right: 4px; font-size: 12.5px; }
.alta-rapida .ar-areas .btn {
  margin: 0 5px 5px 0; border-radius: 20px; padding: 3px 12px;
  background: #fff; border: 1px solid #ccd6dd; color: #4a5b66; font-size: 12px;
}
.alta-rapida .ar-areas .btn:hover { background: #eaf3fb; border-color: #337ab7; color: #2a6496; }
.alta-rapida .ar-lista {
  list-style: none; margin: 10px 0 6px; padding: 6px; max-height: 190px;
  overflow-y: auto; columns: 2; background: #fff;
  border: 1px solid #e4ebf0; border-radius: 7px;
}
.alta-rapida .ar-lista li { break-inside: avoid; padding: 2px 4px; border-radius: 5px; }
.alta-rapida .ar-lista li:hover { background: #f2f6f9; }
.alta-rapida .ar-lista label { font-weight: 500; color: #45535d; cursor: pointer; margin: 0; }

/* Resumen (paso Confirmar) */
.alta-rapida .ar-resumen {
  margin: 0; padding: 16px 18px; background: #f7f9fb;
  border: 1px solid #e4ebf0; border-radius: 9px;
}
.alta-rapida .ar-resumen dt { text-align: left; color: #7a8893; font-weight: 600; font-size: 12.5px; }
.alta-rapida .ar-resumen dd { margin-bottom: 10px; color: #2d3a44; }

/* Footer */
.alta-rapida .modal-footer {
  padding: 14px 22px !important; background: #fafbfc;
  border-top: 1px solid #eef2f5 !important;
}
.alta-rapida .modal-footer .btn { border-radius: 7px; padding: 8px 18px; font-weight: 600; }
.alta-rapida .modal-footer .btn-default { background: #fff; border-color: #ccd6dd; color: #54636e; }
.alta-rapida .modal-footer .btn-default:hover { background: #f1f5f8; border-color: #b4c2cc; }
.alta-rapida .modal-footer .btn-primary { background: #337ab7; border-color: #2f6ea5; }
.alta-rapida .modal-footer .btn-primary:hover { background: #2f6ea5; border-color: #2a6496; }
.alta-rapida .modal-footer .btn-success { background: #2ab27b; border-color: #25a06f; }
.alta-rapida .modal-footer .btn-success:hover { background: #25a06f; }

@media (max-width: 767px) {
  .alta-rapida .ar-lista { columns: 1; }
  .alta-rapida .ar-steps li:not(.active) { display: none; }
  .alta-rapida .ar-steps li.active::after { display: none; }
}
</style>
