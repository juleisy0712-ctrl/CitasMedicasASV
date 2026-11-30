import { inject, Injectable, signal } from '@angular/core';
import { HttpClient, httpResource } from '@angular/common/http';
import { AdministradorCreateInput, AdministradorModel, AdministradorUpdateInput } from '../models/administrador-model';
import { environment } from '../../../environments/environment';

type ParametrosAdministrador = Record<string, string | number | boolean>;
const _SERVIDOR = environment.servidor;

interface RespuestaAdministradores {
  data: AdministradorModel[];
  pagination: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface ParametrosListado {
  offset: number;
  limit: number;
  filtro: ParametrosAdministrador;
}

@Injectable({ providedIn: 'root' })
export class AdministradorService {
  private readonly parametros = signal<ParametrosListado | null>(null);
  private readonly http = inject(HttpClient);

  readonly administradores = httpResource<RespuestaAdministradores>(() => {
    const p = this.parametros();
    if (p === null) {
      return undefined;
    }
    return {
      url: `${_SERVIDOR}/administradores/filter/${p.offset}/${p.limit}`,
      params: p.filtro,
    };
  });

  filtrar(offset: number, limit: number, filtro: ParametrosAdministrador): void {
    this.parametros.set({ offset, limit, filtro: { ...filtro } });
  }

  recargar(): void {
    this.administradores.reload();
  }

  guardar(datos: AdministradorCreateInput | AdministradorUpdateInput, id?: number) {
    if (id !== undefined) {   // Modificando el administrativo
      return this.http.put<any>(`${_SERVIDOR}/administradores/${id}`, datos);
    }
    return this.http.post<any>(`${_SERVIDOR}/administradores`, datos);
  }

  eliminar(id: number) {
    return this.http.delete<any>(`${_SERVIDOR}/administradores/${id}`);
  }
}
