import { Component, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { form, FormField, FormRoot, maxLength, minLength, required, RootFieldContext, SchemaPath, validate } from '@angular/forms/signals';
import {
  AdministradorCreateInput, AdministradorModel, AdministradorUpdateInput
} from '../../../shared/models/administrador-model';

function matchesPattern(
  field: SchemaPath<string>,
  pattern: RegExp,
  message: string,
) {
  return validate(field, (context: RootFieldContext<string>): { kind: string; message: string } | null =>
    pattern.test(context.value()) ? null : { kind: 'pattern', message });
}

interface AdministradorDialogData {
  title: string;
  data?: AdministradorModel;
}

@Component({
  imports: [
    MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule,
    FormRoot, FormField
  ],
  selector: 'app-frm-administrador',
  styleUrl: './frm-administrador.css',
  templateUrl: './frm-administrador.html',
})
export class FrmAdministrador implements OnInit {
  titulo = '';
  private readonly dialogRef = inject(MatDialogRef<FrmAdministrador, AdministradorCreateInput | AdministradorUpdateInput | undefined>);
  private readonly data = inject<AdministradorDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;

  objAdministrador = signal<AdministradorCreateInput>({
    nombre_completo: '',
    username: '',
    password: '',
  });

  // Mismas reglas que AdministradorValidator en Business (RF-03 CA-4)
  frmAdministrador = form(this.objAdministrador, (s) => {
    required(s.nombre_completo, { message: 'El nombre es requerido' });
    minLength(s.nombre_completo, 11, { message: 'El nombre debe tener al menos 11 caracteres' });
    maxLength(s.nombre_completo, 150, { message: 'El nombre no puede tener más de 150 caracteres' });
    matchesPattern(s.nombre_completo, /^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/,
      'Solo letras, entre 2 y 4 palabras');

    required(s.username, { message: 'El usuario es requerido' });
    // Al editar, el usuario solo se valida si se cambia (solo entonces se envía a Business)
    validate(s.username, (c: RootFieldContext<string>) =>
      (this.isEditing && c.value() === this.data.data!.username) || /^[a-z0-9]{8,16}$/.test(c.value())
        ? null
        : { kind: 'pattern', message: 'Entre 8 y 16 letras minúsculas o números, sin espacios' });

    if (!this.isEditing) {
      required(s.password, { message: 'La contraseña es requerida' });
      matchesPattern(s.password, /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,64}$/,
        'Al menos 8 caracteres, con mayúscula, minúscula, número y símbolo (#$@*)');
    }
  }, {
    submission: {
      action: async () => {
        this.dialogRef.close(this.datosAEnviar());
      }
    }
  });

  ngOnInit(): void {
    this.titulo = this.data.title;
    const administrador = this.data.data;
    if (administrador) {
      this.objAdministrador.set({
        nombre_completo: administrador.nombre_completo,
        username: administrador.username,
        password: '',
      });
    }
  }

  /** Al crear se envía todo; al modificar solo nombre/usuario si cambiaron. */
  private datosAEnviar(): AdministradorCreateInput | AdministradorUpdateInput {
    const v = this.objAdministrador();
    if (!this.isEditing) {
      return v;
    }
    const original = this.data.data!;
    const cambios: AdministradorUpdateInput = {};
    if (v.nombre_completo !== original.nombre_completo) cambios.nombre_completo = v.nombre_completo;
    if (v.username !== original.username) cambios.username = v.username;
    return cambios;
  }
}
