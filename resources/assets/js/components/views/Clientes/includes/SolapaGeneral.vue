<template>
	<div ref="topWindows" class="solapa-general">
		<campos-generales ref="campos" :selectedItem="selectedItem" :info="info"></campos-generales>

		<div class="row">
			<div class="col-xs-12 text-right">
		    	<button-type type="back" @click="back()"/>
		    	<button-type v-can="[actionPerm+':U',actionPerm+':C']" type="save" :promise="save"/>
			</div>
		</div>
	</div>
</template>
<script>
import Vue from 'vue'
import config from '../../../../config'
import Api from '../../../../api'
import CamposGenerales from './CamposGenerales'

export default {
  name: 'SolapaGeneral',
  components: {
    CamposGenerales
  },
  props: {
  	selectedItem: {
  		type: Object,
  		require: true
  	},
  	info: {
  		type: Object,
  		require: true
  	},
  	actionPerm: {
  		type: String,
  		required: true,
  		default: 'clientes'
  	},
  },
  data () {
	return {
		title: 'Crear/Editar Cliente',
		uri: 'clientes/',
		apiUrl: '',
	}
  },
  mounted () {
  	this.apiUrl = config.serverURI + this.uri;
  },
  methods: {
    save () {
    	return new Promise((resolve, reject) => {
			this.$refs.campos.validar().then((errores) => {
				if (errores.length > 0) {
					this.$store.dispatch('showErrorNotification', errores)
					this.$nextTick(() => {
						if (this.$refs.topWindows) this.$refs.topWindows.scrollTop = 0;
						reject();
					});
					return;
				}
				Api.store(this.uri, this.selectedItem)
					.then((result) => {
						this.$store.dispatch('showSuccessNotification', result.data.message)
						this.$emit('clientes:save', 'general', result.data.data)
						resolve();
					}, (resp) => {
						let errors = [];
						if (resp.fields) {
							for (var key in resp.fields) {
								errors.push(resp.fields[key][0]);
							}
						}
						this.$store.dispatch('showErrorNotification', errors)
						reject();
					});
			});
      	})
    },

    back() {
    	this.$emit('clientes:back', 'general')
    }
  }
}
</script>
