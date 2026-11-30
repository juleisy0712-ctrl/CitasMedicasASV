import { inject, Injectable, signal } from '@angular/core';
import { HttpClient, httpResource } from '@angular/common/http';
import { PacienteCreateInput, PacienteModel, PacienteUpdateInput } from '../models/paciente-model';
import { environment } from '../../../environments/environment';

type ParametrosPaciente = Record<string, string | number | boolean>;
const _SERVIDOR = environment.servidor;

interface RespuestaPacientes {
  data: PacienteModel[];
  pagination: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface RespuestaPaciente {
  data: PacienteModel | null;
}

interface ParametrosListado {
  offset: number;
  limit: number;
  filtro: ParametrosPaciente;
}

@Injectable({ providedIn: 'root' })
export class PacienteService {
  private readonly parametros = signal<ParametrosListado | null>(null);
  private readonly pacienteId = signal<number | null>(null);
  private readonly http = inject(HttpClient);

  readonly pacientes = httpResource<RespuestaPacientes>(() => {
    const p = this.parametros();
    if (p === null) {
      return undefined;
    }
    return {
      url: `${_SERVIDOR}/pacientes/filter/${p.offset}/${p.limit}`,
      params: p.filtro,
    };
  });

  readonly pacientePorId = httpResource<RespuestaPaciente>(() => {
    const id = this.pacienteId();
    return id === null ? undefined : `${_SERVIDOR}/pacientes/${id}`;
  });

  filtrar(offset: number, limit: number, filtro: ParametrosPaciente): void {
    this.parametros.set({ offset, limit, filtro: { ...filtro } });
  }

  buscarPorId(id: number | null): void {
    this.pacienteId.set(id);
  }

  recargar(): void {
    this.pacientes.reload();
  }

  guardar(datos: PacienteCreateInput | PacienteUpdateInput, id?: number) {
    if (id !== undefined) {   // Modificando el paciente
      return this.http.put<any>(`${_SERVIDOR}/pacientes/${id}`, datos);
    }
    return this.http.post<any>(`${_SERVIDOR}/pacientes`, datos);
  }

  eliminar(id: number) {
    return this.http.delete<any>(`${_SERVIDOR}/pacientes/${id}`);
  }
}
