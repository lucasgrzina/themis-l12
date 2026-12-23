/**
 * Validacion de telefonos de cliente, espejo de App\Support\WaPhone::esValido() en el back.
 * Objetivo: rechazar las cargas mal hechas mas comunes (el "15" local sin codigo de area,
 * numeros incompletos) sin bloquear numeros validos ni los del exterior.
 *
 * - Empieza con "+": internacional (E.164), valido entre 8 y 15 digitos.
 * - Si no: Argentina. Se le quita el 54 de pais, el 9 de celular y el 0 de larga distancia;
 *   el numero nacional resultante debe tener 10 digitos y NO empezar con 15.
 */
export function telefonoValido (valor) {
  const raw = (valor || '').trim()
  if (!raw) return false

  const internacional = raw.charAt(0) === '+'
  let d = raw.replace(/\D+/g, '')
  if (!d) return false

  if (internacional) {
    return d.length >= 8 && d.length <= 15
  }

  if (d.indexOf('54') === 0) {
    d = d.slice(2)
  }
  if (d.length === 11 && (d.charAt(0) === '9' || d.charAt(0) === '0')) {
    d = d.slice(1)
  }
  if (d.indexOf('15') === 0) {
    return false
  }
  return d.length === 10
}

export const MENSAJE_TELEFONO_INVALIDO =
  'El teléfono no es válido: cargá código de área + número (sin el 15), o +código de país para el exterior.'
