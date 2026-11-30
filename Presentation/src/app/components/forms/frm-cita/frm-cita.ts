import { Component, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { form, FormField, FormRoot, maxLength, required, RootFieldContext, validate } from '@angular/forms/signals';
import { CitaInput, CitaModel, OpcionPersona } from '../../../shared/models/cita-model';

interface CitaDialogData {
  title: string;
  data?: CitaModel;
  pacientes: OpcionPersona[];
  medicos: OpcionPersona[];
}

/** Valores del formulario; la fecha usa el formato del input datetime-local. */
type CitaForm = {
  paciente_id: number;
  medico_id: number;
  fecha_hora: string;   // yyyy-MM-ddTHH:mm
  motivo: string;
};

@Component({
  imports: [
    MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatSelectModule,
    FormRoot, FormField
  ],
  selector: 'app-frm-cita',
  styleUrl: './frm-cita.css',
  templateUrl: './frm-cita.html',
})
export class FrmCita implements OnInit {
  titulo = '';
  private readonly dialogRef = inject(MatDialogRef<FrmCita, Partial<CitaInput> | undefined>);
  readonly data = inject<CitaDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;

  objCita = signal<CitaForm>({
    paciente_id: 0,
    medico_id: 0,
    fecha_hora: '',
    motivo: '',
  });

  frmCita = form(this.objCita, (s) => {
    validate(s.paciente_id, (c: RootFieldContext<number>) =>
      c.value() > 0 ? null : { kind: 'required', message: 'Debe elegir un paciente' });
    validate(s.medico_id, (c: RootFieldContext<number>) =>
      c.value() > 0 ? null : { kind: 'required', message: 'Debe elegir un médico' });

    required(s.fecha_hora, { message: 'La fecha y hora es requerida' });
    // RN-01: no se puede crear ni reprogramar en el pasado
    validate(s.fecha_hora, (c: RootFieldContext<string>) => {
      const valor = c.value();
      return !valor || new Date(valor) > new Date()
        ? null
        : { kind: 'pasado', message: 'La fecha y hora no puede estar en el pasado' };
    });

    // RN-06: motivo opcional de máximo 500 caracteres
    maxLength(s.motivo, 500, { message: 'El motivo no puede tener más de 500 caracteres' });
  }, {
    submission: {
      action: async () => {
        this.dialogRef.close(this.cambios());
      }
    }
  });

  ngOnInit(): void {
    this.titulo = this.data.title;
    const cita = this.data.data;
    if (cita) {
      this.objCita.set({
        paciente_id: cita.paciente_id,
        medico_id: cita.medico_id,
        fecha_hora: cita.fecha_hora.substring(0, 16).replace(' ', 'T'),
        motivo: cita.motivo ?? '',
      });
    }
  }

  /** mat-select actualiza el modelo del formulario. */
  elegir(campo: 'paciente_id' | 'medico_id', valor: number): void {
    this.frmCita[campo]().value.set(valor);
    this.frmCita[campo]().markAsTouched();
  }

  /** Al crear se envía todo; al modificar solo los campos que cambiaron. */
  private cambios(): Partial<CitaInput> {
    const valores = this.objCita();
    const datos: CitaInput = {
      paciente_id: valores.paciente_id,
      medico_id: valores.medico_id,
      fecha_hora: valores.fecha_hora.replace('T', ' ') + ':00',   // RN-08: Y-m-d H:i:s
      motivo: valores.motivo.trim() === '' ? null : valores.motivo.trim(),
    };

    const original = this.data.data;
    if (!original) {
      return datos;
    }
    return Object.fromEntries(
      Object.entries(datos).filter(([campo, valor]) => (original as any)[campo] !== valor
        && !(campo === 'motivo' && valor === null && !original.motivo))
    ) as Partial<CitaInput>;
  }
}
