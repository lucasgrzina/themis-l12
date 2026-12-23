<template>
	<div class="campos-generales">
		<div class="row">
			<div class="form-group col-sm-2" v-if="selectedItem.id > 0">
				<label>ID</label>
				<input type="text" v-model="selectedItem.id" :disabled="true" class="form-control">
			</div>
			<div class="form-group col-sm-6" :class="{'has-error': errors.has('nombre')}">
				<label for="nombre" v-if="selectedItem.personeria === 'H'">Nombre Completo</label>
				<label for="nombre" v-if="selectedItem.personeria === 'J'">Razón Social</label>
				<input type="text" name="nombre" v-model="selectedItem.nombre_completo" class="form-control" v-validate="'required'" data-vv-validate-on="none">
				<span class="help-block" v-show="errors.has('nombre')">{{ errors.first('nombre') }}</span>
			</div>
			<div class="form-group col-sm-4" :class="{'has-error': errors.has('cuit')}">
				<label for="cuit">CUIL/CUIT</label>
				<div class="input-group">
					<input type="text" name="cuit" v-model="selectedItem.cuit" class="form-control" v-mask="['##-#######-#', '##-########-#']" v-validate="'required'" data-vv-validate-on="none">
					<span class="input-group-btn">
						<button type="button" class="btn btn-default" @click="traerDeArca" :disabled="arcaCargando" title="Autocompletar identidad y domicilio desde el padrón de ARCA/AFIP">
							<i class="fa" :class="arcaCargando ? 'fa-spinner fa-spin' : 'fa-cloud-download'"></i> ARCA
						</button>
					</span>
				</div>
				<span class="help-block" v-show="errors.has('cuit')">{{ errors.first('cuit') }}</span>
			</div>
		</div>

		<!-- ============================ PERSONA HUMANA ============================ -->
		<template v-if="selectedItem.personeria === 'H'">

			<!-- 1.a Datos de identidad -->
			<div class="box box-seccion">
				<div class="box-header"><h3 class="box-title">Datos de identidad</h3></div>
				<div class="box-body">
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('sexo')}">
						<label for="sexo">Sexo</label>
						<select v-model="selectedItem.sexo" class="form-control" name="sexo" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.sexo" v-bind:value="option.value">{{ option.name }}</option>
						</select>
						<span class="help-block" v-show="errors.has('sexo')">{{ errors.first('sexo') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('tipo_doc_id')}">
						<label for="tipo_doc_id">Tipo Doc.</label>
						<select v-model="selectedItem.tipo_doc_id" class="form-control" name="tipo_doc_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.tipo_doc" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('tipo_doc_id')">{{ errors.first('tipo_doc_id') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('nro_doc')}">
						<label for="nro_doc">Nro. Doc.</label>
						<input type="text" name="nro_doc" v-model="selectedItem.nro_doc" @input="docEditadoManual" class="form-control" v-validate="'required'" data-vv-validate-on="none">
						<span class="help-block" v-show="errors.has('nro_doc')">{{ errors.first('nro_doc') }}</span>
						<span class="help-block text-muted" v-show="docDerivadoDeCuit" style="margin-top:2px;">Derivado del CUIL (editable).</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('fecha_nac')}">
						<label for="fecha_nac">Fecha Nac.</label>
						<datepicker name="fecha_nac" v-model="selectedItem.fecha_nac" :format="'dd/MM/yyyy'" :clear-button="true" v-validate="'required'" data-vv-validate-on="none" placeholder="DD/MM/YYYY"></datepicker>
						<span class="help-block" v-show="errors.has('fecha_nac')">{{ errors.first('fecha_nac') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('nacionalidad')}">
						<label for="nacionalidad">Nacionalidad</label>
						<select v-model="selectedItem.nacionalidad" class="form-control" name="nacionalidad" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.nacionalidad" v-bind:value="option.value">{{ option.name }}</option>
						</select>
						<span class="help-block" v-show="errors.has('nacionalidad')">{{ errors.first('nacionalidad') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('fecha_ing_pais')}" v-if="selectedItem.nacionalidad === 'E'">
						<label for="fecha_ing_pais">Fecha Ing. País</label>
						<datepicker name="fecha_ing_pais" v-model="selectedItem.fecha_ing_pais" :format="'dd/MM/yyyy'" :clear-button="true" v-validate="'required'" data-vv-validate-on="none" placeholder="Ingrese la fecha"></datepicker>
						<span class="help-block" v-show="errors.has('fecha_ing_pais')">{{ errors.first('fecha_ing_pais') }}</span>
					</div>
					<div class="clearfix"></div>
				</div>
			</div>

			<!-- 1.b Datos de estado civil -->
			<div class="box box-seccion">
				<div class="box-header"><h3 class="box-title">Estado civil</h3></div>
				<div class="box-body">
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('estado_civil')}">
						<label for="estado_civil">Estado Civil</label>
						<select v-model="selectedItem.estado_civil" class="form-control" name="estado_civil" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.estado_civil" v-bind:value="option.value">{{ option.name }}</option>
						</select>
						<span class="help-block" v-show="errors.has('estado_civil')">{{ errors.first('estado_civil') }}</span>
					</div>
					<div class="clearfix"></div>
					<fieldset v-if="selectedItem.estado_civil == 'CA' || selectedItem.estado_civil == 'CO' || selectedItem.estado_civil == 'VI'" style="margin:0 15px 10px;">
						<legend style="font-size:14px;">Datos Cónyuge</legend>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('apellido_conyuge')}">
							<label for="apellido_conyuge">Apellido/s</label>
							<input type="text" name="apellido_conyuge" v-model="selectedItem.apellido_conyuge" class="form-control" v-validate="'required'" data-vv-validate-on="none">
							<span class="help-block" v-show="errors.has('apellido_conyuge')">{{ errors.first('apellido_conyuge') }}</span>
						</div>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('nombre_conyuge')}">
							<label for="nombre_conyuge">Nombre/s</label>
							<input type="text" name="nombre_conyuge" v-model="selectedItem.nombre_conyuge" class="form-control" v-validate="'required'" data-vv-validate-on="none">
							<span class="help-block" v-show="errors.has('nombre_conyuge')">{{ errors.first('nombre_conyuge') }}</span>
						</div>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('tipo_doc_conyuge_id')}">
							<label for="tipo_doc_conyuge_id">Tipo Doc.</label>
							<select v-model="selectedItem.tipo_doc_conyuge_id" class="form-control" name="tipo_doc_conyuge_id" v-validate="'required'" data-vv-validate-on="none">
							  <option v-for="option in info.tipo_doc" v-bind:value="option.id">{{ option.nombre }}</option>
							</select>
							<span class="help-block" v-show="errors.has('tipo_doc_conyuge_id')">{{ errors.first('tipo_doc_conyuge_id') }}</span>
						</div>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('nro_doc_conyuge')}">
							<label for="nro_doc_conyuge">Nro. Doc.</label>
							<input type="text" name="nro_doc_conyuge" v-model="selectedItem.nro_doc_conyuge" class="form-control" v-validate="'required'" data-vv-validate-on="none">
							<span class="help-block" v-show="errors.has('nro_doc_conyuge')">{{ errors.first('nro_doc_conyuge') }}</span>
						</div>
						<div class="clearfix"></div>
						<div class="form-group col-sm-4" :class="{'has-error': errors.has('fecha_casamiento')}" v-if="selectedItem.estado_civil == 'CA' || selectedItem.estado_civil == 'VI'">
							<label for="fecha_casamiento">Fecha casamiento</label><br>
							<datepicker name="fecha_casamiento" v-model="selectedItem.fecha_casamiento" :format="'dd/MM/yyyy'" :clear-button="true"></datepicker>
							<span class="help-block" v-show="errors.has('fecha_casamiento')">{{ errors.first('fecha_casamiento') }}</span>
						</div>
						<div class="form-group col-sm-4" :class="{'has-error': errors.has('anios_convivencia')}" v-if="selectedItem.estado_civil == 'CO'">
							<label for="anios_convivencia">Años de convivencia</label>
							<input type="text" name="anios_convivencia" v-model="selectedItem.anios_convivencia" class="form-control" v-mask="['##']">
							<span class="help-block" v-show="errors.has('anios_convivencia')">{{ errors.first('anios_convivencia') }}</span>
						</div>
						<div class="form-group col-sm-4" :class="{'has-error': errors.has('fecha_enviudez')}" v-if="selectedItem.estado_civil == 'VI'">
							<label for="fecha_enviudez">Fecha enviudez</label><br>
							<datepicker name="fecha_enviudez" v-model="selectedItem.fecha_enviudez" :format="'dd/MM/yyyy'" :clear-button="true" placeholder="Ingrese la fecha"></datepicker>
							<span class="help-block" v-show="errors.has('fecha_enviudez')">{{ errors.first('fecha_enviudez') }}</span>
						</div>
						<div class="form-group col-sm-4" :class="{'has-error': errors.has('hijos_comun')}">
							<label for="hijos_comun">Hijos en común</label>
							<input type="text" name="hijos_comun" v-model="selectedItem.hijos_comun" class="form-control" v-mask="['##']">
							<span class="help-block" v-show="errors.has('hijos_comun')">{{ errors.first('hijos_comun') }}</span>
						</div>
						<div class="clearfix"></div>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('telefono_conyuge')}">
							<label for="telefono_conyuge">Teléfono</label>
							<input type="text" name="telefono_conyuge" v-model="selectedItem.telefono_conyuge" class="form-control">
						</div>
						<div class="form-group col-sm-6" :class="{'has-error': errors.has('email_conyuge')}">
							<label for="email_conyuge">Email</label>
							<input type="email" name="email_conyuge" v-model="selectedItem.email_conyuge" class="form-control" v-validate="'email'" data-vv-validate-on="none">
						</div>
						<div class="clearfix"></div>
					</fieldset>
				</div>
			</div>

			<!-- 1.c Datos para localización -->
			<div class="box box-seccion">
				<div class="box-header"><h3 class="box-title">Datos para localización</h3></div>
				<div class="box-body">
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('pais_id')}">
						<label for="pais_id">País</label>
						<select v-model="selectedItem.pais_id" class="form-control" name="pais_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.paises" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('pais_id')">{{ errors.first('pais_id') }}</span>
					</div>
					<div class="form-group col-sm-3" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('provincia_id')}">
						<label for="provincia_id">Provincia</label>
						<select v-model="selectedItem.provincia_id" class="form-control" name="provincia_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.provincias" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('provincia_id')">{{ errors.first('provincia_id') }}</span>
					</div>
					<div class="form-group col-sm-3" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('localidad')}">
						<label for="localidad">Localidad</label>
						<input type="text" name="localidad" v-model="selectedItem.localidad" class="form-control" v-validate="'required'" data-vv-validate-on="none">
						<span class="help-block" v-show="errors.has('localidad')">{{ errors.first('localidad') }}</span>
					</div>
					<div class="form-group col-sm-3" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('cp')}">
						<label for="cp">CP</label>
						<input type="text" name="cp" v-model="selectedItem.cp" class="form-control">
						<span class="help-block" v-show="errors.has('cp')">{{ errors.first('cp') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-12" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('direccion')}">
						<label for="direccion">Dirección</label>
						<input type="hidden" name="direccion" v-model="selectedItem.direccion" v-validate="'required'" data-vv-validate-on="none">
						<autocomplete-direccion v-model="selectedItem.direccion" @seleccion="aplicarDireccionGoogle"></autocomplete-direccion>
						<span class="help-block" v-show="errors.has('direccion')">{{ errors.first('direccion') }}</span>
					</div>
					<div class="form-group col-sm-12" v-if="selectedItem.pais_id != 6" :class="{'has-error': errors.has('clp_extranjero')}">
						<label for="clp_extranjero">Domicilio</label>
						<textarea name="clp_extranjero" v-model="selectedItem.clp_extranjero" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('clp_extranjero')">{{ errors.first('clp_extranjero') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6">
						<tel-email :items="selectedItem.telefonos" :type="'T'" :can-edit="true"></tel-email>
					</div>
					<div class="form-group col-sm-6">
						<tel-email :items="selectedItem.emails" :type="'E'" :can-edit="true"></tel-email>
					</div>
				</div>
			</div>

			<!-- Datos administrativos (se pueden completar en una segunda instancia) -->
			<div class="box box-seccion box-admin">
				<div class="box-header">
					<h3 class="box-title">Datos administrativos</h3>
					<small class="text-muted">(se pueden completar luego)</small>
				</div>
				<div class="box-body">
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('fecha_entrevista')}">
						<label for="fecha_entrevista">Fecha 1ra Ent.</label>
						<datepicker v-model="selectedItem.fecha_entrevista" :format="'dd/MM/yyyy'" :clear-button="true" v-validate="'required'" data-vv-validate-on="none" placeholder="Ingrese la fecha"></datepicker>
						<span class="help-block" v-show="errors.has('fecha_entrevista')">{{ errors.first('fecha_entrevista') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('categoria')}">
						<label for="categoria">Categoría</label>
						<select v-model="selectedItem.categoria" class="form-control" name="categoria">
						  <option :value="null"></option>
						  <option v-for="option in info.categorias" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('categoria')">{{ errors.first('categoria') }}</span>
					</div>
					<div v-if="selectedItem.categoria === 'E'" class="form-group col-sm-3" :class="{'has-error': errors.has('empresa_referencia_id')}">
						<label for="empresa_referencia_id">Empresa de referencia</label>
						<select v-model="selectedItem.empresa_referencia_id" class="form-control" name="empresa_referencia_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.empresas_referencia" v-bind:value="option.id">{{ option.razon_social }}</option>
						</select>
						<span class="help-block" v-show="errors.has('empresa_referencia_id')">{{ errors.first('empresa_referencia_id') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('tipo_aporte_id')}">
						<label for="tipo_aporte_id">Tipo aporte</label>
						<select v-model="selectedItem.tipo_aporte_id" class="form-control" name="tipo_aporte_id">
						  <option v-for="option in info.tipos_aporte" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('tipo_aporte_id')">{{ errors.first('tipo_aporte_id') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('ubicacion_carpeta')}">
						<label for="ubicacion_carpeta">Ubicación carpeta</label>
						<input type="text" name="ubicacion_carpeta" v-model="selectedItem.ubicacion_carpeta" class="form-control">
						<span class="help-block" v-show="errors.has('ubicacion_carpeta')">{{ errors.first('ubicacion_carpeta') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('nro_correlativo')}">
						<label for="nro_correlativo">Nro. Correlativo</label>
						<input type="text" name="nro_correlativo" v-model="selectedItem.nro_correlativo" class="form-control" v-mask="['#########']">
						<span class="help-block" v-show="errors.has('nro_correlativo')">{{ errors.first('nro_correlativo') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('clave_seguridad_social')}">
						<label for="clave_seguridad_social">Clave Seg. Social</label>
						<input type="text" name="clave_seguridad_social" v-model="selectedItem.clave_seguridad_social" class="form-control">
						<span class="help-block" v-show="errors.has('clave_seguridad_social')">{{ errors.first('clave_seguridad_social') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('clave_fiscal')}">
						<label for="clave_fiscal">Clave Fiscal</label>
						<input type="text" name="clave_fiscal" v-model="selectedItem.clave_fiscal" class="form-control">
						<span class="help-block" v-show="errors.has('clave_fiscal')">{{ errors.first('clave_fiscal') }}</span>
					</div>
					<div class="clearfix"></div>
				</div>
			</div>
		</template>

		<!-- ============================ PERSONA JURÍDICA ============================ -->
		<template v-if="selectedItem.personeria === 'J'">

			<!-- Datos de la sociedad -->
			<div class="box box-seccion">
				<div class="box-header"><h3 class="box-title">Datos de la sociedad</h3></div>
				<div class="box-body">
					<div class="form-group col-sm-4" :class="{'has-error': errors.has('tipo_sociedad_id')}">
						<label for="tipo_sociedad_id">Tipo Soc.</label>
						<select v-model="selectedItem.tipo_sociedad_id" class="form-control" name="tipo_sociedad_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.tipos_soc" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('tipo_sociedad_id')">{{ errors.first('tipo_sociedad_id') }}</span>
					</div>
					<div class="form-group col-sm-4" :class="{'has-error': errors.has('cond_iva_id')}">
						<label for="cond_iva_id">Cond. IVA</label>
						<select v-model="selectedItem.cond_iva_id" class="form-control" name="cond_iva_id">
						  <option v-for="option in info.cond_iva" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('cond_iva_id')">{{ errors.first('cond_iva_id') }}</span>
					</div>
					<div class="form-group col-sm-4" :class="{'has-error': errors.has('libros_estudio')}">
						<label for="libros_estudio">Libros en el estudio</label>
						<select v-model="selectedItem.libros_estudio" class="form-control" name="libros_estudio">
						  <option v-for="option in info.libros_estudio" v-bind:value="option.value">{{ option.name }}</option>
						</select>
						<span class="help-block" v-show="errors.has('libros_estudio')">{{ errors.first('libros_estudio') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('nombre_rep_legal')}">
						<label for="nombre_rep_legal">Rep. Legal</label>
						<input type="text" name="nombre_rep_legal" v-model="selectedItem.nombre_rep_legal" class="form-control">
						<span class="help-block" v-show="errors.has('nombre_rep_legal')">{{ errors.first('nombre_rep_legal') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('directorio')}">
						<label for="directorio">Autoridades / Directorio</label>
						<textarea name="directorio" v-model="selectedItem.directorio" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('directorio')">{{ errors.first('directorio') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('fecha_vto_directorio')}">
						<label for="fecha_vto_directorio">Vto. Directorio</label>
						<datepicker name="fecha_vto_directorio" v-model="selectedItem.fecha_vto_directorio" :format="'dd/MM/yyyy'" :clear-button="true" placeholder="Ingrese la fecha"></datepicker>
						<span class="help-block" v-show="errors.has('fecha_vto_directorio')">{{ errors.first('fecha_vto_directorio') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('actividad')}">
						<label for="actividad">Actividad que presta</label>
						<textarea name="actividad" v-model="selectedItem.actividad" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('actividad')">{{ errors.first('actividad') }}</span>
					</div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('facultades')}">
						<label for="facultades">Facultades para absolver posiciones</label>
						<textarea name="facultades" v-model="selectedItem.facultades" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('facultades')">{{ errors.first('facultades') }}</span>
					</div>
					<div class="clearfix"></div>
				</div>
			</div>

			<!-- Datos para localización -->
			<div class="box box-seccion">
				<div class="box-header"><h3 class="box-title">Datos para localización</h3></div>
				<div class="box-body">
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('dom_fiscal')}">
						<label for="dom_fiscal">Domicilio Fiscal</label>
						<textarea name="dom_fiscal" v-model="selectedItem.dom_fiscal" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('dom_fiscal')">{{ errors.first('dom_fiscal') }}</span>
					</div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('sede_social')}">
						<label for="sede_social">Sede Social</label>
						<textarea name="sede_social" v-model="selectedItem.sede_social" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('sede_social')">{{ errors.first('sede_social') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="ar-subtitulo">Domicilio Postal</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('pais_id')}">
						<label for="pais_id">País</label>
						<select v-model="selectedItem.pais_id" class="form-control" name="pais_id" v-validate="'required'" data-vv-validate-on="none">
						  <option v-for="option in info.paises" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('pais_id')">{{ errors.first('pais_id') }}</span>
					</div>
					<div class="form-group col-sm-3" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('provincia_id')}">
						<label for="provincia_id">Provincia</label>
						<select v-model="selectedItem.provincia_id" class="form-control" name="provincia_id" data-vv-validate-on="none">
						  <option v-for="option in info.provincias" v-bind:value="option.id">{{ option.nombre }}</option>
						</select>
						<span class="help-block" v-show="errors.has('provincia_id')">{{ errors.first('provincia_id') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-3" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('localidad')}">
						<label for="localidad">Localidad</label>
						<input type="text" name="localidad" v-model="selectedItem.localidad" class="form-control" data-vv-validate-on="none">
						<span class="help-block" v-show="errors.has('localidad')">{{ errors.first('localidad') }}</span>
					</div>
					<div class="form-group col-sm-2" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('cp')}">
						<label for="cp">CP</label>
						<input type="text" name="cp" v-model="selectedItem.cp" class="form-control">
						<span class="help-block" v-show="errors.has('cp')">{{ errors.first('cp') }}</span>
					</div>
					<div class="form-group col-sm-12" v-if="selectedItem.pais_id != 6" :class="{'has-error': errors.has('clp_extranjero')}">
						<label for="clp_extranjero">Domicilio</label>
						<textarea name="clp_extranjero" v-model="selectedItem.clp_extranjero" class="form-control"></textarea>
						<span class="help-block" v-show="errors.has('clp_extranjero')">{{ errors.first('clp_extranjero') }}</span>
					</div>
					<div class="form-group col-sm-7" v-if="selectedItem.pais_id == 6" :class="{'has-error': errors.has('direccion')}">
						<label for="direccion">Dirección</label>
						<autocomplete-direccion v-model="selectedItem.direccion" @seleccion="aplicarDireccionGoogle"></autocomplete-direccion>
						<span class="help-block" v-show="errors.has('direccion')">{{ errors.first('direccion') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-6">
						<tel-email :items="selectedItem.telefonos" :type="'T'" :can-edit="true"></tel-email>
					</div>
					<div class="form-group col-sm-6">
						<tel-email :items="selectedItem.emails" :type="'E'" :can-edit="true"></tel-email>
					</div>
				</div>
			</div>

			<!-- Datos administrativos -->
			<div class="box box-seccion box-admin">
				<div class="box-header">
					<h3 class="box-title">Datos administrativos</h3>
					<small class="text-muted">(se pueden completar luego)</small>
				</div>
				<div class="box-body">
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('fecha_entrevista')}">
						<label for="fecha_entrevista">Fecha 1ra Ent.</label>
						<datepicker v-model="selectedItem.fecha_entrevista" :format="'dd/MM/yyyy'" :clear-button="true" v-validate="'required'" data-vv-validate-on="none" placeholder="Ingrese la fecha"></datepicker>
						<span class="help-block" v-show="errors.has('fecha_entrevista')">{{ errors.first('fecha_entrevista') }}</span>
					</div>
					<div class="form-group col-sm-6" :class="{'has-error': errors.has('ubicacion_carpeta')}">
						<label for="ubicacion_carpeta">Ubicación carpeta</label>
						<input type="text" name="ubicacion_carpeta" v-model="selectedItem.ubicacion_carpeta" class="form-control">
						<span class="help-block" v-show="errors.has('ubicacion_carpeta')">{{ errors.first('ubicacion_carpeta') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('nro_correlativo')}">
						<label for="nro_correlativo">Nro. Correlativo</label>
						<input type="text" name="nro_correlativo" v-model="selectedItem.nro_correlativo" class="form-control" v-mask="['#########']">
						<span class="help-block" v-show="errors.has('nro_correlativo')">{{ errors.first('nro_correlativo') }}</span>
					</div>
					<div class="clearfix"></div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('clave_seguridad_social')}">
						<label for="clave_seguridad_social">Clave Seg. Social</label>
						<input type="text" name="clave_seguridad_social" v-model="selectedItem.clave_seguridad_social" class="form-control">
						<span class="help-block" v-show="errors.has('clave_seguridad_social')">{{ errors.first('clave_seguridad_social') }}</span>
					</div>
					<div class="form-group col-sm-3" :class="{'has-error': errors.has('clave_fiscal')}">
						<label for="clave_fiscal">Clave Fiscal</label>
						<input type="text" name="clave_fiscal" v-model="selectedItem.clave_fiscal" class="form-control">
						<span class="help-block" v-show="errors.has('clave_fiscal')">{{ errors.first('clave_fiscal') }}</span>
					</div>
					<div class="clearfix"></div>
				</div>
			</div>
		</template>

		<!-- Confirmacion de autocompletado desde ARCA cuando hay campos cargados que cambiarian -->
		<modal v-model="arcaModal.show" title="Datos de ARCA" class="themis-modal" effect="fade" :backdrop="false">
			<div slot="modal-body" class="modal-body">
				<p v-if="arcaModal.fuente === 'mock'" class="text-muted">
					<i class="fa fa-info-circle"></i> Modo de prueba: estos son datos de ejemplo (ARCA aún no está configurado con credenciales).
				</p>
				<p>Algunos campos ya tienen datos cargados. ¿Qué querés hacer con los que trae ARCA?</p>
				<table class="table table-condensed ar-cambios">
					<thead><tr><th>Campo</th><th>Actual</th><th>ARCA</th></tr></thead>
					<tbody>
						<tr v-for="c in arcaModal.conflictos" :key="c.key">
							<td><strong>{{ c.label }}</strong></td>
							<td class="text-muted">{{ c.actualLegible || '—' }}</td>
							<td>{{ c.nuevoLegible }}</td>
						</tr>
					</tbody>
				</table>
				<ul v-if="arcaModal.advertencias.length" class="text-red" style="margin-top:8px;">
					<li v-for="(a, i) in arcaModal.advertencias" :key="i">{{ a }}</li>
				</ul>
			</div>
			<div slot="modal-footer" class="modal-footer">
				<button type="button" class="btn btn-default pull-left" @click="arcaModal.show = false">Cancelar</button>
				<button type="button" class="btn btn-default" @click="aplicarArca(false)">Solo completar vacíos</button>
				<button type="button" class="btn btn-primary" @click="aplicarArca(true)">Sobrescribir con ARCA</button>
			</div>
		</modal>
	</div>
</template>
<script>
import Vue from 'vue'
import { datepicker, modal } from 'vue-strap'
import Api from '../../../../api'
import TelEmail from './TelEmail'
import AutocompleteDireccion from './AutocompleteDireccion'

export default {
  name: 'CamposGenerales',
  components: {
    datepicker,
    modal,
    TelEmail,
    AutocompleteDireccion
  },
  props: {
  	selectedItem: {
  		type: Object,
  		required: true
  	},
  	info: {
  		type: Object,
  		required: true
  	}
  },
  data () {
	return {
		docDerivadoDeCuit: false,
		arcaCargando: false,
		arcaModal: { show: false, conflictos: [], nuevos: {}, advertencias: [], fuente: null },
	}
  },
  mounted () {
  	// Argentina por defecto en altas nuevas (es el caso mas comun) para habilitar el combo
  	// de provincia/localidad sin un paso extra.
  	if (!this.selectedItem.id && !this.selectedItem.pais_id) {
  		this.selectedItem.pais_id = 6;
  	}
  },
  watch: {
  	'selectedItem.cuit' () {
  		if (this.selectedItem.personeria === 'H') {
  			this.derivarDocDeCuit();
  		}
  	}
  },
  methods: {
  	// ~99% de las personas humanas tienen el DNI dentro del CUIL. Se deriva Tipo+Nro de documento
  	// del CUIL para evitar recargarlo; queda editable y solo completa lo que esta vacio.
  	docDniId () {
  		const list = (this.info && this.info.tipo_doc) || [];
  		const norm = s => (s || '').toUpperCase().replace(/[^A-Z]/g, '');
  		const d = list.find(o => norm(o.nombre) === 'DNI');
  		return d ? d.id : null;
  	},
  	derivarDocDeCuit () {
  		const c = (this.selectedItem.cuit || '').replace(/\D+/g, '');
  		if (c.length < 10) return;
  		const medio = c.slice(2, c.length - 1); // quita tipo (2) y digito verificador (1)
  		const dni = String(parseInt(medio, 10) || '');
  		if (!dni) return;
  		// Solo autocompleta si el Nro. Doc. esta vacio o si todavia esta en "modo derivado":
  		// asi, mientras se tipea el CUIL, el valor derivado se actualiza hasta el definitivo,
  		// pero no pisa un numero que el usuario haya cargado a mano.
  		if (!this.selectedItem.nro_doc || this.docDerivadoDeCuit) {
  			this.selectedItem.nro_doc = dni;
  			this.docDerivadoDeCuit = true;
  		}
  		if (!this.selectedItem.tipo_doc_id) {
  			const id = this.docDniId();
  			if (id) this.selectedItem.tipo_doc_id = id;
  		}
  	},
  	// El usuario edito el Nro. Doc. manualmente: salimos del modo derivado para no pisarlo.
  	docEditadoManual () {
  		this.docDerivadoDeCuit = false;
  	},

  	// Valida todos los campos (veeValidate) + regla de negocio "al menos un telefono".
  	// Devuelve una Promise que resuelve a un array de mensajes de error (vacio = valido).
  	validar () {
  		return this.$validator.validateAll().then((result) => {
  			const errores = [];
  			if (!result) {
  				this.errors.all().forEach(m => errores.push(m));
  			}
  			if (!this.selectedItem.telefonos || this.selectedItem.telefonos.length < 1) {
  				errores.push('Ingrese al menos un teléfono');
  			}
  			return errores;
  		});
  	},

  	// El usuario eligio una direccion del autocompletado de Google: completa provincia/localidad/CP
  	// (la direccion ya la setea el componente via v-model). Sobrescribe directo: fue una eleccion explicita.
  	aplicarDireccionGoogle (campos) {
  		Object.keys(campos || {}).forEach((k) => {
  			if (k !== 'direccion') this.selectedItem[k] = campos[k];
  		});
  	},

  	// --- Autocompletado desde el padron de ARCA/AFIP ---
  	// Consulta el padron por CUIT y autocompleta identidad + domicilio. Los campos vacios se
  	// completan directo; si algun campo ya cargado cambiaria, pregunta antes de pisar (modal).
  	traerDeArca () {
  		const digitos = (this.selectedItem.cuit || '').replace(/\D+/g, '');
  		if (digitos.length !== 11) {
  			this.$store.dispatch('showErrorNotification', ['Ingresá un CUIL/CUIT completo (11 dígitos) para consultar ARCA.']);
  			return;
  		}
  		this.arcaCargando = true;
  		Api.get('clientes/padron/' + digitos).then((resp) => {
  			this.arcaCargando = false;
  			const data = resp.data;
  			const campos = data.campos || {};
  			const nuevos = {};
  			const conflictos = [];

  			// La personeria que informa ARCA es un cambio estructural: se trata como conflicto si difiere.
  			if (data.personeria && data.personeria !== this.selectedItem.personeria) {
  				conflictos.push({
  					key: 'personeria', label: 'Personería',
  					actual: this.selectedItem.personeria, nuevo: data.personeria,
  					actualLegible: this.textoPersoneria(this.selectedItem.personeria),
  					nuevoLegible: this.textoPersoneria(data.personeria),
  				});
  			}

  			Object.keys(campos).forEach((k) => {
  				if (k === 'cuit') return; // es el que usamos para consultar; no tiene sentido pisarlo
  				const nuevo = campos[k];
  				const actual = this.selectedItem[k];
  				const vacio = actual === null || actual === undefined || actual === '';
  				if (vacio) {
  					nuevos[k] = nuevo;
  				} else if (String(actual) !== String(nuevo)) {
  					conflictos.push({
  						key: k, label: this.labelCampo(k), actual, nuevo,
  						actualLegible: this.valorLegible(k, actual),
  						nuevoLegible: this.valorLegible(k, nuevo),
  					});
  				}
  			});

  			if (conflictos.length === 0) {
  				this.aplicarCampos(nuevos);
  				const msg = ['Datos de ARCA aplicados.'].concat(data.advertencias || []);
  				this.$store.dispatch(data.advertencias && data.advertencias.length ? 'showErrorNotification' : 'showSuccessNotification', data.advertencias && data.advertencias.length ? data.advertencias : msg[0]);
  			} else {
  				this.arcaModal = { show: true, conflictos, nuevos, advertencias: data.advertencias || [], fuente: data.fuente };
  			}
  		}, (err) => {
  			this.arcaCargando = false;
  			const msg = (err && err.message) ? err.message : 'No se pudo consultar ARCA.';
  			this.$store.dispatch('showErrorNotification', [msg]);
  		});
  	},
  	aplicarArca (sobrescribir) {
  		this.aplicarCampos(this.arcaModal.nuevos);
  		if (sobrescribir) {
  			this.arcaModal.conflictos.forEach((c) => this.setCampo(c.key, c.nuevo));
  		}
  		this.arcaModal.show = false;
  		this.$store.dispatch('showSuccessNotification', 'Datos de ARCA aplicados.');
  	},
  	aplicarCampos (campos) {
  		Object.keys(campos).forEach((k) => this.setCampo(k, campos[k]));
  	},
  	setCampo (k, v) {
  		if (k === 'personeria') {
  			this.selectedItem.personeria = v;
  		} else {
  			this.selectedItem[k] = v;
  		}
  		// Si ARCA trajo el Nro. Doc., salimos del modo "derivado del CUIL" para no pisarlo luego.
  		if (k === 'nro_doc') {
  			this.docDerivadoDeCuit = false;
  		}
  	},
  	labelCampo (k) {
  		const m = {
  			nombre_completo: 'Nombre / Razón social', tipo_doc_id: 'Tipo doc.', nro_doc: 'Nro. documento',
  			direccion: 'Dirección', localidad: 'Localidad', cp: 'CP', pais_id: 'País', provincia_id: 'Provincia',
  			cond_iva_id: 'Cond. IVA', actividad: 'Actividad',
  		};
  		return m[k] || k;
  	},
  	textoPersoneria (p) {
  		return p === 'J' ? 'Persona jurídica' : 'Persona humana';
  	},
  	// Resuelve un valor a texto legible: los IDs (provincia, tipo doc, cond IVA, pais) via los combos.
  	valorLegible (k, v) {
  		const buscar = (lista, idKey, nameKey) => {
  			const o = (lista || []).find((x) => String(x[idKey]) === String(v));
  			return o ? o[nameKey] : v;
  		};
  		if (k === 'provincia_id') return buscar(this.info.provincias, 'id', 'nombre');
  		if (k === 'tipo_doc_id') return buscar(this.info.tipo_doc, 'id', 'nombre');
  		if (k === 'cond_iva_id') return buscar(this.info.cond_iva, 'id', 'nombre');
  		if (k === 'pais_id') return buscar(this.info.paises, 'id', 'nombre');
  		return v;
  	}
  }
}
</script>
<style scoped>
.campos-generales .box-seccion {
	box-shadow: none;
	border: 1px solid #e4ebf0;
	border-top: 3px solid #337ab7;
	border-radius: 6px;
	margin-bottom: 14px;
}
.campos-generales .box-seccion > .box-header {
	border-bottom: 1px solid #f0f3f5;
}
.campos-generales .box-seccion .box-title {
	font-size: 15px;
	font-weight: 600;
	color: #2a6496;
}
.campos-generales .box-admin {
	border-top-color: #9aa7b0;
	background: #fcfdfe;
}
.campos-generales .box-admin .box-title {
	color: #5a6b76;
}
.campos-generales .input-group-btn .btn { white-space: nowrap; }
.ar-cambios td, .ar-cambios th { vertical-align: middle !important; }
.campos-generales .ar-subtitulo {
	clear: both;
	width: 100%;
	padding: 4px 15px 6px;
	margin-bottom: 6px;
	font-weight: 600;
	color: #5a6b76;
	border-bottom: 1px dashed #e0e7ec;
}
</style>
