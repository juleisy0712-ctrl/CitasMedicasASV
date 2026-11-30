import { Component, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { PacienteCreateInput, PacienteModel, PacienteUpdateInput } from '../../../shared/models/paciente-model';
import { form, FormField, FormRoot, maxLength, minLength, required, RootFieldContext, SchemaPath, validate } from '@angular/forms/signals';

function matchesPattern(
  field: SchemaPath<string>,
  pattern: RegExp,
  message: string,
  optional = false,
) {
  return validate(field, (context: RootFieldContext<string>): { kind: string; message: string } | null => {
    const value = context.value();
    return (optional && !value) || pattern.test(value)
      ? null
      : { kind: 'pattern', message };
  });
}

interface PacienteDialogData {
  title: string;
  data?: PacienteModel;
}

type PacienteForm = Required<Omit<PacienteCreateInput, 'telefono'>> & { telefono: string };

@Component({
  imports: [
    MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule,
    FormRoot, FormField
  ],
  selector: 'app-frm-paciente',
  styleUrl: './frm-paciente.css',
  templateUrl: './frm-paciente.html',
})
export class FrmPaciente implements OnInit {
  titulo = '';
  private readonly dialogRef = inject(MatDialogRef<FrmPaciente, PacienteCreateInput | PacienteUpdateInput | undefined>);
  private readonly data = inject<PacienteDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;
  readonly hoy = new Date().toISOString().substring(0, 10);

  objPaciente = signal<PacienteForm>({
    cedula: '',
    nombre_completo: '',
    fecha_nacimiento: '',
    telefono: '',
    username: '',
    password: '',
  });

  frmPaciente = form(this.objPaciente, (s) => {
    required(s.cedula, { message: 'La cédula es requerida' });
    matchesPattern(s.cedula, /^(?:[1-9][0-9]{8}|5[0-9]{11})$/,
      'Debe tener 9 dígitos, o 12 dígitos iniciando con 5 si es DIMEX');

    required(s.nombre_completo, { message: 'El nombre es requerido' });
    minLength(s.nombre_completo, 11, { message: 'El nombre debe tener al menos 11 caracteres' });
    maxLength(s.nombre_completo, 150, { message: 'El nombre no puede tener más de 150 caracteres' });
    matchesPattern(s.nombre_completo, /^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/,
      'Solo letras, entre 2 y 4 palabras');

    required(s.fecha_nacimiento, { message: 'La fecha de nacimiento es requerida' });
    validate(s.fecha_nacimiento, (c: RootFieldContext<string>) =>
      !c.value() || c.value() <= this.hoy ? null : { kind: 'futura', message: 'No puede ser una fecha futura' });

    matchesPattern(s.telefono, /^[2-9][0-9]{3}-[0-9]{4}$/, 'Formato de teléfono inválido (####-####)', true);

    if (!this.isEditing) {
      required(s.username, { message: 'El usuario es requerido' });
      matchesPattern(s.username, /^[a-z0-9]{8,16}$/, 'Entre 8 y 16 letras minúsculas o números, sin espacios');

      required(s.password, { message: 'La contraseña es requerida' });
      matchesPattern(s.password, /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,16}$/,
        'Entre 8 y 16 caracteres, con mayúscula, minúscula, número y símbolo (#$@*)');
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
    const paciente = this.data.data;
    if (paciente) {
      this.objPaciente.set({
        cedula: paciente.cedula,
        nombre_completo: paciente.nombre_completo,
        fecha_nacimiento: paciente.fecha_nacimiento,
        telefono: paciente.telefono ?? '',
        username: '',
        password: '',
      });
    }
  }

  /** Al crear se envía todo; al modificar solo lo que cambió (sin usuario ni contraseña). */
  private datosAEnviar(): PacienteCreateInput | PacienteUpdateInput {
    const v = this.objPaciente();
    const telefono = v.telefono.trim() === '' ? null : v.telefono.trim();

    if (!this.isEditing) {
      return { ...v, telefono };
    }

    const original = this.data.data!;
    const cambios: PacienteUpdateInput = {};
    if (v.cedula !== original.cedula) cambios.cedula = v.cedula;
    if (v.nombre_completo !== original.nombre_completo) cambios.nombre_completo = v.nombre_completo;
    if (v.fecha_nacimiento !== original.fecha_nacimiento) cambios.fecha_nacimiento = v.fecha_nacimiento;
    if (telefono !== (original.telefono ?? null)) cambios.telefono = telefono ?? '';
    return cambios;
  }
}
