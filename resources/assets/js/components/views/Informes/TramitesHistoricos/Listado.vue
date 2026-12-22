<template>
<div>
	<config-archivado v-if="area.id > 0" v-model="showConfig" :area-id="area.id" :area-nombre="areaTitulo"></config-archivado>
		<div class="box box-primary box-solid themis-modal">
        <div class="box-header with-border modal-header">
          <h3 class="box-title">Filtros</h3>
          <div class="box-tools pull-right">
            <button type="button" v-can="['tramites:CA']" class="btn btn-box-tool" title="Configuración de archivado" @click="showConfig = true"><i class="fa fa-cog"></i>
            </button>
            <button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-minus"></i>
            </button>
          </div>
          <!-- /.box-tools -->
        </div>
        <!-- /.box-header -->
        <div class="box-body">
        	<fieldset class="transparente" :disabled="!canFilter">
		      <form class="row">

				<div class="form-group col-sm-3" :class="{'has-error': errors.has('filtros.desde')}">
					<label for="desde" style="display:block;">Desde</label>
					<datepicker name="desde" v-model="filtros.desde" :format="'dd/MM/yyyy'" :clear-button="true"  placeholder="DD/MM/AAAA"></datepicker>
					<span class="help-block" v-show="errors.has('filtros.desde')">{{ errors.first('filtros.desde') }}</span>
				</div>	
				<div class="form-group col-sm-3" :class="{'has-error': errors.has('filtros.hasta')}">
					<label for="hasta" style="display:block;">Hasta</label>
					<datepicker name="hasta" v-model="filtros.hasta" :format="'dd/MM/yyyy'" :clear-button="true"  placeholder="DD/MM/AAAA"></datepicker>
					<span class="help-block" v-show="errors.has('filtros.hasta')">{{ errors.first('filtros.hasta') }}</span>
				</div>	
				<div v-if="soyResponsable()" class="form-group col-sm-3">
					<label for="responsable_id">Abogado Resp.</label>
					  <select v-model="filtros.responsable_id" class="form-control" name="responsable_id">
					  	  <option v-bind:value="0">Todos</option>
						  <option v-for="option in info.responsables" v-bind:value="option.id">
						    {{ option.name }}
						  </option>
					  </select>
				</div>					
				<div class="form-group col-sm-3">
						<label for="estado_tramite_id">Estado Trámite</label>
						  <select v-model="filtros.estado_tramite_id" class="form-control" name="estado_tramite_id">
						  	  <option :value="null">Todos</option>
							  <option v-for="option in info.estado_tra" v-bind:value="option.id">
							    {{ option.nombre }}
							  </option>
						  </select>
					</div>
					<!--div class="form-group col-sm-3" :class="{'has-error': errors.has('filtros.area_id')}">
					<label for="area_id">Área</label>
					  <select v-model="filtros.area_id" class="form-control" name="area_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.areas" v-bind:value="option.id">
						    {{ option.nombre }}
						  </option>
					  </select>
					<span class="help-block" v-show="errors.has('area_id')">{{ errors.first('area_id') }}</span>
				</div-->											      	
	            <div class="form-group col-sm-3">
	            	<label for="carpeta_destruida">Carpeta destruida</label>
	            	<select v-model="filtros.carpeta_destruida" class="form-control" name="carpeta_destruida">
	            		<option value="todos">Todos</option>
	            		<option value="si">Sí</option>
	            		<option value="no">No</option>
	            	</select>
	            </div>
	            <div class="form-group col-sm-3">
	            	<label style="display:block;" class="hidden-xs">&nbsp;</label>
	            	<button-type type="filter" @click="doFilter" :disabled="!canFilter"/>
	            </div>
		      </form>       
		    </fieldset>      	


        </div>
        <!-- /.box-body -->
  	</div>
	<div class="box">
        <div  v-if="firstFilter" class="box-header">
          <h3 class="box-title">&nbsp;</h3>
          <div class="box-tools">
            <button-type type="print" @click="print()"/>
          </div>
        </div>
        <!-- /.box-header -->
        <div v-if="firstFilter" class="box-body table-responsive no-padding">
	        <table class="table">
	            <tbody>
		        	<tr>
						<template v-if="area.id === 1">
							<th class="sortable" @click="ordenarPor('expediente')">Expediente <i class="fa" :class="iconoOrden('expediente')"></i></th>		
						</template>
						<th class="sortable" @click="ordenarPor('cliente')">Cliente <i class="fa" :class="iconoOrden('cliente')"></i></th>
						<th>Fecha</th>
						<th>Empresa Ref.</th>
						<th>Abogados Resp.</th>
						<th>Tipo Tramite</th>
						<th>Estado</th>
						<th class="sortable" @click="ordenarPor('fecha_archivo')">Fecha Archivo <i class="fa" :class="iconoOrden('fecha_archivo')"></i></th>
						<th>Usuario Archivo</th>
						<th class="text-center">Carpeta destruida</th>
		            </tr>
		            <tr v-for="item in list.data.data" v-if="!list.loading">
						<template v-if="area.id === 1">
							<td>{{ item.expediente }}</td>
						</template>
						<td>{{ item.nombre_cliente }}</td>
						<td>{{ item.tramite_f_inicio | dateFormat }}</td>
						<td>{{ item.empresas_referencia }}</td>
						<td>{{ item.responsables }}</td>
						<td>{{ item.tipo_tramite }}</td>
						<td>{{ item.estado_tramite }}</td>
						<td>{{ item.fecha_archivo | dateFormat }}</td>
						<td>{{ item.usuario_archivo }}</td>
						<td class="text-center">
							<i v-if="item.carpeta_destruida" class="fa fa-check text-green" :title="destruidaTitle(item)" style="font-size:16px;"></i>
							<button v-else v-can="['tramites:DC']" type="button" class="btn btn-xs btn-default" title="Marcar carpeta como destruida" @click="destruir(item)">
								<i class="fa fa-square-o"></i>
							</button>
						</td>
		            </tr>

		            <tr v-if="!list.loading && list.data.data && list.data.data.length == 0">
		            	<td colspan="10">No se encontraron resultados</td>
		            </tr>
		        	<tr v-if="list.loading">
		        		<td colspan="10">
		        			<pulse-loader :loading="list.loading"></pulse-loader>
		        		</td>
		        	</tr>            
	          	</tbody>
				<tfoot>
					<tr>
						<td colspan="2" v-if="list.data && list.data.total > 1">
							<strong>Total trámites informados:</strong> {{ list.data.total }}
						</td>							
						<td colspan="8" class="text-right">
							<pagination v-if="list.data.data.length > 0" :limit="5" :data="list.data" @pagination-change-page="changePage"></pagination>
						</td>
					</tr>	
				</tfoot>
	  		</table>
        </div>
        <div v-else class="box-body text-center">
        	<p>Para comenzar, cargue los parámetros y haga click en "Filtrar"</p>
        </div>
        <!-- /.box-body -->
  	</div>
</div>  		
</template>

<script>

import moment from 'moment'
import Vue from 'vue'
import { mapGetters,mapState } from 'vuex'
import { datepicker } from 'vue-strap'
import config from '../../../../config'
import Api from '../../../../api'
import vSelect from "vue-select"
import pagination from 'laravel-vue-pagination'
import ConfigArchivado from './ConfigArchivado.vue'

export default {
	name: 'InfExpJud',
	components: {
		datepicker,
		vSelect,
		pagination,
		ConfigArchivado
	},
	data() {
		return {
			showConfig: false,
			canFilter: false,
			firstFilter: false,
			info: {
				areas: [],
				estado_tra: []
			},
			apiUrl: '',
			uri: 'informes/tramites-historicos',			
			filtros: {
				/*desde: moment().subtract(1,'years').format('DD/MM/YYYY'),
				hasta: moment().format('DD/MM/YYYY'),*/
				desde: '',
				hasta: '',
				area_id: 0,
				user_id: 0, 
				responsable_area: false,
				responsable_id: 0,
				estado_tramite_id: null,
				carpeta_destruida: 'todos',
				sort_by: 'fecha_archivo',
				sort_dir: 'desc',
				page: 1
			},
			list: {
				pagination: {},
				data: {
					data: []
				},
				loading: false
			}
		}
	},
	computed: {
		area: function() {
			let _area = {
				id: 0,
				nombre: this.$route.params.area
			};
			switch(this.$route.params.area.toLowerCase()) {
				case 'previsional':
					_area.id = 1;
					break;
				case 'laboral':
					_area.id = 2;
					break;
				case 'civil':
					_area.id = 3;
					break;
				case 'comercial':
					_area.id = 4;
					break;
				case 'societario':
					_area.id = 5;
					break;

			}
			return _area;
		},
		areaTitulo: function() {
			let n = String(this.area.nombre || '');
			return n.charAt(0).toUpperCase() + n.slice(1).toLowerCase();
		},
		...mapGetters([
			'isResponsableArea'
		]),
	    ...mapState([
	      'authUser'
	    ])		  		
	}, 		
	mounted () {
		this.apiUrl = config.serverURI.concat('informes').concat(this.uri);
		this.filtros.area_id = this.area.id;
		Promise.all([
				Api.combos('responsables/'+this.area.id),
				Api.combos('informes/tramites-historicos/'+this.area.id)
			]).then(([respResponsables, respEstados]) => {
				this.info.responsables = respResponsables.data;
				this.info.estado_tra = respEstados.data.estado_tra;
				this.filtros.responsable_id = 0;
				this.canFilter = true;
				// El listado arranca ya filtrado (sin esperar el click en "Filtrar").
				this.doFilter();
			});			
	}, 	
	methods: {
		doFilter() {
			this.firstFilter = true;
			this.filtros.page = 1;
			this.filtros.user_id = this.authUser.id;
	    	this.errors.clear('filtros');

	    	/*if (this.filtros.desde === '') {
	    		this.addError('desde', 'Campo requerido','server','filtros');
	    	}
	    	if (this.filtros.hasta === '') {
	    		this.addError('hasta', 'Campo requerido','server','filtros');
	    	}*/

			this.$validator.validateAll('filtros').then((result) => {
	     	    if (result && this.errors.items.length < 1) {
	     	    	this.getData();
		        } else {
		        	this.list.loading = false;
		        }
	      	},errors => {
	      		this.list.loading = false;
	      	});

		},
		// Click en el encabezado: misma columna alterna asc/desc; otra columna arranca asc
		// (fecha de archivo arranca desc, que es lo mas util para esa columna).
		ordenarPor(col) {
			if (this.filtros.sort_by === col) {
				this.filtros.sort_dir = this.filtros.sort_dir === 'asc' ? 'desc' : 'asc';
			} else {
				this.filtros.sort_by = col;
				this.filtros.sort_dir = col === 'fecha_archivo' ? 'desc' : 'asc';
			}
			if (this.firstFilter && this.canFilter) {
				this.filtros.page = 1;
				this.getData();
			}
		},
		iconoOrden(col) {
			if (this.filtros.sort_by !== col) {
				return 'fa-sort text-muted';
			}
			return this.filtros.sort_dir === 'asc' ? 'fa-sort-asc' : 'fa-sort-desc';
		},
		changePage(page) {
			this.filtros.page = page;
			this.getData();
		},
		getData() {
 	    	this.list.loading = true;
	    	Api.post(this.uri,this.filtros).then((result) => {
	    		this.list.data.data.length = 0;
	    		this.list.data = result.data;

	    		this.list.loading = false;
	    	}, errors => {
	    		this.list.data.data.length = 0;
	    		this.list.data = [];
	    		this.list.loading = false;
	    	})			    		      	
		},
		print() {
			let queryString = Object.keys(this.filtros).map((key) => {
				if (this.filtros[key] != null) {
			    	return encodeURIComponent(key) + '=' + encodeURIComponent(this.filtros[key]);
			    }
			}).join('&');
			
			document.location = Laravel.webDomain.concat('/informes/tramites-historicos/?').concat(queryString);
		},		
		destruidaTitle(item) {
			let t = 'Carpeta destruida';
			if (item.fecha_destruccion) {
				t += ' el ' + moment(item.fecha_destruccion).format('DD/MM/YYYY');
			}
			if (item.usuario_destruccion) {
				t += ' por ' + item.usuario_destruccion;
			}
			return t;
		},
		destruir(item) {
			this.$dialog.confirm('La destrucción de la carpeta física es DEFINITIVA y no se puede deshacer.<br><br>¿Confirma que desea marcar esta carpeta como destruida?', {loader: true, html: true})
				.then((dialog) => {
					Api.post(this.uri + '/' + item.tramite_id + '/destruir').then((result) => {
						item.carpeta_destruida = true;
						item.fecha_destruccion = result.data.fecha_destruccion;
						item.usuario_destruccion = result.data.usuario_destruccion;
						dialog.close();
					}, (error) => {
						dialog.close();
						let msg = (error.response && error.response.data && error.response.data.message)
							? error.response.data.message
							: 'No se pudo marcar la carpeta como destruida.';
						alert(msg);
					});
				});
		},
		soyResponsable() {
			let res = this.isResponsableArea(this.area.id);
			if (res) {
				this.filtros.responsable_area = true;
			} else {
				this.filtros.responsable_area = false;
			}
			return res;
		}
	}

};	

</script>
<style scoped>
	.form-group{
		vertical-align:top;
	}
	th.sortable {
		cursor: pointer;
		white-space: nowrap;
		user-select: none;
	}
	th.sortable:hover {
		background: #f4f6f9;
	}
	.pagination {
		margin-top: 0;
		margin-bottom: 0; 
	}
</style>

