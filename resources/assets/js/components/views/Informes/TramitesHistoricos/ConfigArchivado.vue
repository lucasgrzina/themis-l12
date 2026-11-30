<template>
<modal v-model="show" class="themis-modal config-archivado" effect="fade" :backdrop="false" large>
  <div slot="modal-header" class="modal-header">
    <button type="button" class="close" @click="cerrar"><span>&times;</span></button>
    <h4 class="modal-title"><i class="fa fa-cog"></i> Configuración de archivado — {{ areaNombre }}</h4>
  </div>

  <div slot="modal-body" class="modal-body" v-if="show">
    <div v-if="cargando" class="text-center" style="padding:30px;"><i class="fa fa-spinner fa-spin"></i> Cargando…</div>

    <div v-else-if="errorCarga" class="alert alert-danger">{{ errorCarga }}</div>

    <form v-else @submit.prevent="guardar">
      <div class="alert alert-info small">
        Todos los días a las 00:00 se archivan los trámites de esta área que estén en alguno de los
        <strong>estados</strong> elegidos y cuya <strong>fecha de inicio</strong> supere la antigüedad indicada.
        Se genera un informe Excel con la ubicación de las carpetas físicas para su posterior destrucción.
      </div>

      <div class="row">
        <div class="col-sm-12">
          <div class="checkbox cfg-activo">
            <label>
              <input type="checkbox" v-model="form.activo">
              <strong>Archivado automático activo</strong> para el área {{ areaNombre }}
            </label>
          </div>
        </div>
      </div>

      <fieldset :disabled="guardando" :class="{'cfg-apagado': !form.activo}">
        <div class="row">
          <div class="form-group col-sm-4">
            <label for="cfg_anios">Antigüedad mínima (años)</label>
            <input id="cfg_anios" type="number" min="1" max="50" step="1" class="form-control" v-model.number="form.antiguedad_anios">
            <span class="help-block">Se toman trámites con fecha de inicio de hace más de estos años.</span>
          </div>

          <div class="form-group col-sm-8">
            <label for="cfg_usuario_sistema">Usuario que figura como "Usuario archivo"</label>
            <select id="cfg_usuario_sistema" class="form-control" v-model="form.usuario_sistema_id">
              <option :value="null">Sistema (sin usuario)</option>
              <option v-for="u in info.usuarios" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
            <span class="help-block">Es el usuario que se registra como quien archivó los trámites en forma automática.</span>
          </div>
        </div>

        <div class="row">
          <div class="form-group col-sm-12">
            <label>Estados a archivar</label>
            <div v-if="info.estados.length === 0" class="text-muted">Esta área no tiene estados de trámite cargados.</div>
            <div class="cfg-estados" v-else>
              <label class="checkbox-inline" v-for="e in info.estados" :key="e.id">
                <input type="checkbox" :value="e.id" v-model="form.estados"> {{ e.nombre }}<span v-if="!e.vigente" class="text-muted"> (no vigente)</span>
              </label>
            </div>
          </div>
        </div>

        <div class="row">
          <div class="col-sm-12">
            <label>Usuarios a avisar cuando se genera el informe</label>

            <div v-if="!teamsHabilitado" class="alert alert-warning small" style="margin-bottom:10px;">
              Teams no está habilitado en este servidor (<code>TEAMS_ENABLED</code> / <code>TEAMS_WEBHOOK_URL</code>): los avisos por Teams no se enviarán hasta que se configure.
            </div>

            <div class="form-inline cfg-agregar">
              <select class="form-control" v-model="nuevoUsuarioId">
                <option :value="null">Seleccione un usuario…</option>
                <option v-for="u in usuariosDisponibles" :key="u.id" :value="u.id">{{ u.name }} ({{ u.email }})</option>
              </select>
              <button type="button" class="btn btn-default" :disabled="!nuevoUsuarioId" @click="agregarUsuario">
                <i class="fa fa-plus"></i> Agregar
              </button>
            </div>

            <table class="table table-condensed table-bordered cfg-usuarios">
              <thead>
                <tr>
                  <th>Usuario</th>
                  <th>Email</th>
                  <th class="text-center" style="width:90px;">Email</th>
                  <th class="text-center" style="width:90px;">Teams</th>
                  <th style="width:44px;"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(u, idx) in form.usuarios" :key="u.user_id">
                  <td>
                    {{ u.name }}
                    <span v-if="!u.activo" class="label label-warning" title="Dado de baja: no recibirá avisos">Inactivo</span>
                  </td>
                  <td>{{ u.email || '—' }}</td>
                  <td class="text-center"><input type="checkbox" v-model="u.notificar_email"></td>
                  <td class="text-center"><input type="checkbox" v-model="u.notificar_teams"></td>
                  <td class="text-center">
                    <button type="button" class="btn btn-xs btn-danger" title="Quitar" @click="quitarUsuario(idx)"><i class="fa fa-trash"></i></button>
                  </td>
                </tr>
                <tr v-if="form.usuarios.length === 0">
                  <td colspan="5" class="text-muted text-center">Nadie será avisado: el informe solo se guarda en el servidor.</td>
                </tr>
              </tbody>
            </table>
            <span class="help-block">El email incluye el Excel adjunto. Por Teams se envía un resumen (sin adjunto).</span>
          </div>
        </div>
      </fieldset>

      <div v-if="error" class="alert alert-danger">{{ error }}</div>
      <div v-if="ok" class="alert alert-success">{{ ok }}</div>
    </form>
  </div>

  <div slot="modal-footer" class="modal-footer">
    <button type="button" class="btn btn-default" @click="cerrar">Cerrar</button>
    <button type="button" class="btn btn-primary" :disabled="cargando || !!errorCarga || guardando" @click="guardar">
      <i class="fa" :class="guardando ? 'fa-spinner fa-spin' : 'fa-save'"></i> Guardar
    </button>
  </div>
</modal>
</template>

<script>
import { modal } from 'vue-strap'
import Api from '../../../../api'

export default {
  name: 'ConfigArchivado',
  components: { modal },
  props: {
    value: { type: Boolean, default: false },
    areaId: { type: Number, required: true },
    areaNombre: { type: String, default: '' }
  },
  data () {
    return {
      cargando: false,
      guardando: false,
      errorCarga: '',
      error: '',
      ok: '',
      teamsHabilitado: true,
      info: { estados: [], usuarios: [] },
      form: this.formVacio(),
      nuevoUsuarioId: null
    }
  },
  computed: {
    show: {
      get () { return this.value },
      set (v) { this.$emit('input', v) }
    },
    // Usuarios activos que todavía no están en la lista de avisos.
    usuariosDisponibles () {
      const usados = this.form.usuarios.map(u => u.user_id)
      return this.info.usuarios.filter(u => usados.indexOf(u.id) === -1)
    }
  },
  watch: {
    value (abierto) {
      if (abierto) {
        this.cargar()
      }
    }
  },
  methods: {
    formVacio () {
      return { activo: false, antiguedad_anios: 2, estados: [], usuario_sistema_id: null, usuarios: [] }
    },
    mensaje (e, defecto) {
      return (e && e.response && e.response.data && e.response.data.message) ? e.response.data.message : defecto
    },
    aplicar (data) {
      this.info.estados = data.combos.estados
      this.info.usuarios = data.combos.usuarios
      this.teamsHabilitado = data.teams_habilitado
      const c = data.config
      this.form = {
        activo: c.activo,
        antiguedad_anios: c.antiguedad_anios,
        estados: c.estados.slice(),
        usuario_sistema_id: c.usuario_sistema_id,
        usuarios: c.usuarios.map(u => Object.assign({}, u))
      }
    },
    cargar () {
      this.cargando = true
      this.errorCarga = ''
      this.error = ''
      this.ok = ''
      this.nuevoUsuarioId = null
      Api.get('informes/archivado-config/' + this.areaId).then((resp) => {
        this.aplicar(resp.data)
        this.cargando = false
      }, (e) => {
        this.errorCarga = this.mensaje(e, 'No se pudo cargar la configuración.')
        this.cargando = false
      })
    },
    agregarUsuario () {
      const u = this.info.usuarios.find(x => x.id === this.nuevoUsuarioId)
      if (!u) { return }
      this.form.usuarios.push({
        user_id: u.id, name: u.name, email: u.email, activo: true,
        notificar_email: true, notificar_teams: false
      })
      this.nuevoUsuarioId = null
    },
    quitarUsuario (idx) {
      this.form.usuarios.splice(idx, 1)
    },
    guardar () {
      this.error = ''
      this.ok = ''

      const anios = parseInt(this.form.antiguedad_anios, 10)
      if (!anios || anios < 1 || anios > 50) {
        this.error = 'La antigüedad debe ser un número de años entre 1 y 50.'
        return
      }
      if (this.form.activo && this.form.estados.length === 0) {
        this.error = 'Para activar el archivado automático seleccione al menos un estado.'
        return
      }

      this.guardando = true
      Api.request('PUT', 'informes/archivado-config/' + this.areaId, {
        activo: this.form.activo,
        antiguedad_anios: anios,
        estados: this.form.estados,
        usuario_sistema_id: this.form.usuario_sistema_id,
        usuarios: this.form.usuarios.map(u => ({
          user_id: u.user_id,
          notificar_email: !!u.notificar_email,
          notificar_teams: !!u.notificar_teams
        }))
      }).then((resp) => {
        this.aplicar(resp.data.data)
        this.ok = 'Configuración guardada.'
        this.guardando = false
      }, (e) => {
        this.error = this.mensaje(e, 'No se pudo guardar la configuración.')
        this.guardando = false
      })
    },
    cerrar () {
      this.show = false
    }
  }
}
</script>

<style scoped>
.cfg-activo { margin: 0 0 15px; padding: 10px 12px; background: #f5f9fc; border-left: 3px solid #337ab7; }
.cfg-apagado { opacity: .6; }
.cfg-estados label { margin-right: 18px; margin-bottom: 6px; }
.cfg-agregar { margin-bottom: 10px; }
.cfg-agregar select { min-width: 340px; max-width: 100%; }
.cfg-usuarios { margin-bottom: 4px; }
.cfg-usuarios th { background: #f4f6f9; }
</style>
