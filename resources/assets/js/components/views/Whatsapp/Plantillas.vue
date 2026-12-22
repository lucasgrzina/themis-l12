<template>
  <div class="wa-plantillas">
    <div class="box box-success">
      <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-whatsapp text-green"></i> Plantillas de WhatsApp</h3>
        <div class="pull-right">
          <button class="btn btn-sm btn-default" :disabled="sincronizando" @click="sincronizar">
            <i :class="sincronizando ? 'fa fa-spinner fa-spin' : 'fa fa-refresh'"></i>
            Sincronizar desde Meta
          </button>
        </div>
      </div>
      <div class="box-body">
        <p class="text-muted">
          Las plantillas se crean y aprueban en Meta. Acá se sincronizan y se asocian a un <strong>evento</strong> de Themis
          para los avisos. Un evento puede estar mapeado a una sola plantilla.
        </p>

        <div v-if="aviso" :class="['alert', aviso.tipo === 'error' ? 'alert-danger' : 'alert-success']">
          {{ aviso.texto }}
          <a href="javascript:void(0)" class="pull-right" @click="aviso = null"><i class="fa fa-times"></i></a>
        </div>

        <pulse-loader v-if="cargando" :loading="true" color="#00a65a"></pulse-loader>

        <p v-else-if="templates.length === 0" class="text-muted">
          No hay plantillas. Usá <strong>Sincronizar desde Meta</strong> para traerlas (requiere credenciales válidas).
        </p>

        <table v-else class="table table-striped wa-tpl-table">
          <thead>
            <tr>
              <th>Nombre</th>
              <th>Idioma</th>
              <th>Categoría</th>
              <th>Estado</th>
              <th>Cuerpo</th>
              <th>Evento</th>
              <th class="text-center">Activa</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="t in templates" :key="t.id">
              <td><code>{{ t.meta_name }}</code></td>
              <td>{{ t.idioma }}</td>
              <td>{{ t.categoria }}</td>
              <td>
                <span :class="['label', t.estado === 'APPROVED' ? 'label-success' : (t.estado === 'REJECTED' ? 'label-danger' : 'label-default')]">
                  {{ t.estado || '—' }}
                </span>
              </td>
              <td class="wa-tpl-cuerpo">
                <span :title="t.cuerpo">{{ t.cuerpo }}</span>
                <small v-if="t.variables.length" class="text-muted">· {{ t.variables.length }} var.</small>
              </td>
              <td>
                <select class="form-control input-sm" v-model="t.evento">
                  <option :value="null">— Sin evento —</option>
                  <option v-for="(label, key) in eventos" :key="key" :value="key">{{ label }}</option>
                </select>
              </td>
              <td class="text-center">
                <input type="checkbox" v-model="t.activo">
              </td>
              <td>
                <button class="btn btn-xs btn-success" :disabled="t._guardando" @click="guardar(t)">
                  <i :class="t._guardando ? 'fa fa-spinner fa-spin' : 'fa fa-save'"></i>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script>
import Api from '../../../api'

export default {
  name: 'WhatsappPlantillas',
  data () {
    return {
      templates: [],
      eventos: {},
      cargando: false,
      sincronizando: false,
      aviso: null
    }
  },
  mounted () {
    this.cargar()
  },
  methods: {
    cargar () {
      this.cargando = true
      Api.get('whatsapp/templates/admin').then((resp) => {
        const d = resp.data || {}
        this.templates = (d.templates || []).map(t => Object.assign({ _guardando: false }, t))
        this.eventos = d.eventos || {}
        this.cargando = false
      }).catch(() => { this.cargando = false })
    },
    guardar (t) {
      t._guardando = true
      Api.request('PUT', 'whatsapp/templates/' + t.id, { evento: t.evento, activo: t.activo }).then(() => {
        t._guardando = false
        this.aviso = { tipo: 'ok', texto: 'Plantilla "' + t.meta_name + '" actualizada.' }
      }).catch((e) => {
        t._guardando = false
        this.aviso = { tipo: 'error', texto: (e.response && e.response.data && e.response.data.message) || 'No se pudo guardar.' }
      })
    },
    sincronizar () {
      this.sincronizando = true
      this.aviso = null
      Api.request('POST', 'whatsapp/templates/sync').then((resp) => {
        this.sincronizando = false
        const salida = (resp.data && resp.data.data && resp.data.data.salida) || 'Sincronización completa.'
        this.aviso = { tipo: 'ok', texto: salida }
        this.cargar()
      }).catch((e) => {
        this.sincronizando = false
        this.aviso = { tipo: 'error', texto: (e.response && e.response.data && e.response.data.message) || 'No se pudo sincronizar.' }
      })
    }
  }
}
</script>

<style>
.wa-plantillas .wa-tpl-table td { vertical-align: middle; }
.wa-plantillas .wa-tpl-cuerpo { max-width: 320px; }
.wa-plantillas .wa-tpl-cuerpo span { display: inline-block; max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; }
.wa-plantillas select.input-sm { min-width: 180px; }
</style>
