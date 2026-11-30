export interface PacienteModel {
  id?: number;
  usuario_id?: number;
  cedula: string;
  nombre_completo: string;
  fecha_nacimiento: string;   // Y-m-d
  telefono?: string | null;
  username?: string;
  password?: string;
}
export type PacienteCreateInput = Omit<PacienteModel, 'id' | 'usuario_id'>;
export type PacienteUpdateInput = Partial<Pick<PacienteModel, 'cedula' | 'nombre_completo' | 'fecha_nacimiento' | 'telefono'>>;
