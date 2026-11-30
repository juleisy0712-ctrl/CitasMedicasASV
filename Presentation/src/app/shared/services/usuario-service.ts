import { inject, Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { environment } from '../../../environments/environment';

const _SERVIDOR = environment.servidor;

export interface CambioPassword {
  password_actual: string;
  password_nueva: string;
  password_confirmacion: string;
}

// Contraseñas. Uso /usuarios porque /auth no revisa el token
@Injectable({ providedIn: 'root' })
export class UsuarioService {
  private readonly http = inject(HttpClient);

  // No mando id, Business lo saca del token
  cambiarPassword(datos: CambioPassword) {
    return this.http.patch<{ message: string }>(`${_SERVIDOR}/usuarios/password`, datos);
  }

  // Solo el admin, pone una contraseña temporal
  resetPassword(usuarioId: number, password: string) {
    return this.http.patch<{ message: string }>(`${_SERVIDOR}/usuarios/reset-password/${usuarioId}`, { password });
  }
}
