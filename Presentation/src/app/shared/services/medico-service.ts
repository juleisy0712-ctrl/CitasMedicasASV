import { inject, Injectable, signal } from '@angular/core';
import { HttpClient, httpResource } from '@angular/common/http';
import { MedicoCreateInput, MedicoModel } from '../models/medico-model';
import { environment } from '../../../environments/environment';

type ParametrosMedico = Record<string, string | number | boolean>;
const _SERVIDOR = environment.servidor;
interface RespuestaMedicos {
  data: MedicoModel[];
  pagination: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface RespuestaMedico {
  data: MedicoModel | null;
}

export interface Especialidad {
  id: number;
  nombre: string;
}

@Injectable({ providedIn: 'root' })
export class MedicoService {
  private readonly parametros = signal<ParametrosMedico | null>(null);
  private readonly medicoId = signal<number | null>(null);
  private readonly http = inject(HttpClient);
  
  readonly medicos = httpResource<RespuestaMedicos>(() => {
    const parametros = this.parametros();
    if (parametros === null) {
      return undefined;
    }

    return {
      url:  `${_SERVIDOR}/medicos/filter/0/5`,
      params: parametros,
    };
  });

  // Lista de especialidades para el desplegable del formulario
  readonly especialidades = httpResource<{ data: Especialidad[] }>(() => `${_SERVIDOR}/especialidades`);

  readonly medicoPorId = httpResource<RespuestaMedico>(() => {
    const id = this.medicoId();
    return id === null ? undefined : `${_SERVIDOR}/medicos/${id}`;
  });

  filtrar(parametros: ParametrosMedico): void {
    // ...parametros usando el operador spread para crear un nuevo objeto y evitar mutaciones
    this.parametros.set({ ...parametros });
  }

  buscarPorId(id: number): void {
    this.medicoId.set(id);
  }

 eliminar(id: number) {
    return this.http.delete<any>(`${_SERVIDOR}/medicos/${id}`);
  }

 guardar(datos: MedicoCreateInput, id?: number) {
    if (id !== undefined) { //Modificando el cliente
      return this.http.put<any>(`${_SERVIDOR}/medicos/${id}`, datos);
    } else { //Nuevo cliente
      return this.http.post<any>(`${_SERVIDOR}/medicos`, datos);
    }
  }
}
