export interface AdministradorModel {
  id?: number;
  usuario_id?: number;
  nombre_completo: string;
  username: string;
  password?: string;
}
export type AdministradorCreateInput = Required<Omit<AdministradorModel, 'id' | 'usuario_id'>>;
export type AdministradorUpdateInput = Partial<Pick<AdministradorModel, 'nombre_completo' | 'username'>>;
