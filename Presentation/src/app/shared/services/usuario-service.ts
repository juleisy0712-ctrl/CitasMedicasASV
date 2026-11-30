import { inject, Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { environment } from '../../../environments/environment';

const _SERVIDOR = environment.servidor;

export interface CambioPassword {
  password_actual: string;
  password_nueva: string;
  password_confirmacion: string;
}

/**
 * Contraseñas (RF-05). Las rutas están bajo /usuarios porque /auth no pasa
 * por la validación del JWT en Business.
 */
@Injectable({ providedIn: 'root' })
export class UsuarioService {
  private readonly http = inject(HttpClient);

  /** El usuario lo toma Business del token, no se envía ningún id. */
  cambiarPassword(datos: CambioPassword) {
    return this.http.patch<{ message: string }>(`${_SERVIDOR}/usuarios/password`, datos);
  }

  /** Solo Admin: asigna una contraseña temporal a otro usuario. */
  resetPassword(usuarioId: number, password: string) {
    return this.http.patch<{ message: string }>(`${_SERVIDOR}/usuarios/reset-password/${usuarioId}`, { password });
  }
}
