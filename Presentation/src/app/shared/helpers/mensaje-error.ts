import { HttpErrorResponse } from '@angular/common/http';

// Saca el mensaje de error que manda Business para mostrarlo
export function mensajeError(respuesta: unknown, porDefecto = 'Ocurrió un error inesperado.'): string {
  if (!(respuesta instanceof HttpErrorResponse)) {
    return porDefecto;
  }
  if (respuesta.status === 0) {
    return 'No se pudo conectar con el servidor.';
  }

  const cuerpo = respuesta.error;
  if (typeof cuerpo?.error === 'string') {
    return cuerpo.error;
  }
  if (cuerpo?.errors && typeof cuerpo.errors === 'object') {
    return Object.values(cuerpo.errors).join(' ');
  }
  return porDefecto;
}
