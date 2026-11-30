import { inject, Injectable, signal } from '@angular/core';
import { HttpClient, httpResource } from '@angular/common/http';
import { CitaInput, CitaModel, EstadoCita, FiltroCitas, OpcionPersona } from '../models/cita-model';
import { environment } from '../../../environments/environment';

const _SERVIDOR = environment.servidor;

interface RespuestaCitas {
  data: CitaModel[];
  pagination?: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface RespuestaOpciones {
  data: OpcionPersona[];
}

interface ParametrosListado {
  offset: number;
  limit: number;
  filtro: FiltroCitas;
}

@Injectable({ providedIn: 'root' })
export class CitaService {
  private readonly http = inject(HttpClient);
  private readonly parametros = signal<ParametrosListado | null>(null);
  private readonly verMisCitas = signal(false);
  private readonly cargarOpciones = signal(false);

  // Admin: todas las citas paginadas
  readonly citas = httpResource<RespuestaCitas>(() => {
    const p = this.parametros();
    if (p === null) {
      return undefined;
    }
    // Quito los filtros vacíos
    const params = Object.fromEntries(
      Object.entries(p.filtro).filter(([, valor]) => valor !== '' && valor !== undefined && valor !== null)
    ) as Record<string, string | number>;

    return { url: `${_SERVIDOR}/citas/filter/${p.offset}/${p.limit}`, params };
  });

  // Médico o paciente: sus citas
  readonly misCitas = httpResource<RespuestaCitas>(() =>
    this.verMisCitas() ? `${_SERVIDOR}/citas/mis-citas` : undefined
  );

  // Listas de pacientes y médicos para el admin
  readonly medicos = httpResource<RespuestaOpciones>(() =>
    this.cargarOpciones() ? `${_SERVIDOR}/medicos` : undefined
  );
  readonly pacientes = httpResource<RespuestaOpciones>(() =>
    this.cargarOpciones() ? `${_SERVIDOR}/pacientes` : undefined
  );

  filtrar(offset: number, limit: number, filtro: FiltroCitas): void {
    this.parametros.set({ offset, limit, filtro: { ...filtro } });
  }

  cargarMisCitas(): void {
    this.verMisCitas.set(true);
  }

  // La primera vez las carga y después las refresca, por si se agregó un paciente o médico
  cargarListas(): void {
    if (this.cargarOpciones()) {
      this.medicos.reload();
      this.pacientes.reload();
    } else {
      this.cargarOpciones.set(true);
    }
  }

  // Refresca la tabla sin recargar la página
  recargar(): void {
    if (this.parametros() !== null) {
      this.citas.reload();
    }
    if (this.verMisCitas()) {
      this.misCitas.reload();
    }
  }

  guardar(datos: Partial<CitaInput>, id?: number) {
    if (id !== undefined) {
      return this.http.put<any>(`${_SERVIDOR}/citas/${id}`, datos);
    }
    return this.http.post<any>(`${_SERVIDOR}/citas`, datos);
  }

  cancelar(id: number) {
    return this.http.patch<any>(`${_SERVIDOR}/citas/cancel/${id}`, {});
  }

  cambiarEstado(id: number, estado: Exclude<EstadoCita, 'Programada'>) {
    return this.http.patch<any>(`${_SERVIDOR}/citas/estado/${id}`, { estado });
  }

  eliminar(id: number) {
    return this.http.delete<any>(`${_SERVIDOR}/citas/${id}`);
  }
}
