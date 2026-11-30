export type EstadoCita = 'Programada' | 'Completada' | 'Cancelada';

export interface CitaModel {
  id: number;
  paciente_id: number;
  medico_id: number;
  fecha_hora: string;          // Y-m-d H:i:s (RN-08)
  estado: EstadoCita;
  motivo?: string | null;
  paciente?: string;
  medico?: string;
  especialidad?: string;
  // Solo en las citas del médico (para "Ver paciente")
  paciente_cedula?: string;
  paciente_fecha_nacimiento?: string;
  paciente_telefono?: string | null;
}

export type CitaInput = Pick<CitaModel, 'paciente_id' | 'medico_id' | 'fecha_hora' | 'motivo'>;

export interface FiltroCitas {
  estado?: EstadoCita | '';
  medico_id?: number | '';
  paciente_id?: number | '';
  desde?: string;   // Y-m-d
  hasta?: string;   // Y-m-d
}

/** Opción de las listas de paciente / médico. */
export interface OpcionPersona {
  id: number;
  nombre_completo: string;
}

/** Texto que se muestra para cada estado ("Atendido" para Completada). */
export const ETIQUETA_ESTADO: Record<EstadoCita, string> = {
  Programada: 'Programada',
  Completada: 'Atendido',
  Cancelada: 'Cancelada',
};
