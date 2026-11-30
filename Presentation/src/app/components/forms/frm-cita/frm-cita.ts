import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatIconModule } from '@angular/material/icon';
import { form, FormField, FormRoot, maxLength, required, RootFieldContext, validate } from '@angular/forms/signals';
import { CitaInput, CitaModel, OpcionPersona } from '../../../shared/models/cita-model';

interface CitaDialogData {
  title: string;
  data?: CitaModel;
  pacientes: OpcionPersona[];
  medicos: OpcionPersona[];
}

// El input datetime-local usa yyyy-MM-ddTHH:mm
type CitaForm = {
  paciente_id: number;
  medico_id: number;
  fecha_hora: string;   // yyyy-MM-ddTHH:mm
  motivo: string;
};

@Component({
  imports: [
    MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatAutocompleteModule, MatIconModule,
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

  // Lo que se escribe en los buscadores de paciente y médico
  textoPaciente = signal('');
  textoMedico = signal('');

  pacientesFiltrados = computed(() => this.filtrar(this.data.pacientes, this.textoPaciente()));
  medicosFiltrados = computed(() => this.filtrar(this.data.medicos, this.textoMedico()));

  objCita = signal<CitaForm>({
    paciente_id: 0,
    medico_id: 0,
    fecha_hora: '',
    motivo: '',
  });

  frmCita = form(this.objCita, (s) => {
    validate(s.paciente_id, (c: RootFieldContext<number>) =>
      c.value() > 0 ? null : { kind: 'required', message: 'Busque y elija un paciente de la lista' });
    validate(s.medico_id, (c: RootFieldContext<number>) =>
      c.value() > 0 ? null : { kind: 'required', message: 'Busque y elija un médico de la lista' });

    required(s.fecha_hora, { message: 'La fecha y hora es requerida' });
    // No en el pasado (RN-01)
    validate(s.fecha_hora, (c: RootFieldContext<string>) => {
      const valor = c.value();
      return !valor || new Date(valor) > new Date()
        ? null
        : { kind: 'pasado', message: 'La fecha y hora no puede estar en el pasado' };
    });

    // Máximo 500 caracteres (RN-06)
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
      this.textoPaciente.set(this.nombreDe(this.data.pacientes, cita.paciente_id) || cita.paciente || '');
      this.textoMedico.set(this.nombreDe(this.data.medicos, cita.medico_id) || cita.medico || '');
    }
  }

  // Lo que se ve en el buscador después de elegir
  mostrarNombre = (persona: OpcionPersona | string | null): string =>
    typeof persona === 'string' ? persona : persona?.nombre_completo ?? '';

  // Al escribir se borra lo elegido hasta que escoja uno de la lista
  buscar(campo: 'paciente_id' | 'medico_id', texto: string): void {
    (campo === 'paciente_id' ? this.textoPaciente : this.textoMedico).set(texto);
    this.frmCita[campo]().value.set(0);
  }

  // Busca por nombre o cédula, sin importar tildes ni mayúsculas
  private filtrar(lista: OpcionPersona[], texto: string): OpcionPersona[] {
    const sinTildes = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const buscado = sinTildes(texto.trim());
    return buscado === ''
      ? lista
      : lista.filter((p) => sinTildes(p.nombre_completo).includes(buscado) || (p.cedula ?? '').includes(buscado));
  }

  private nombreDe(lista: OpcionPersona[], id: number): string {
    return lista.find((p) => p.id === id)?.nombre_completo ?? '';
  }

  // Paso la persona elegida al formulario y dejo su nombre en el buscador
  elegir(campo: 'paciente_id' | 'medico_id', persona: OpcionPersona): void {
    (campo === 'paciente_id' ? this.textoPaciente : this.textoMedico).set(persona.nombre_completo);
    this.frmCita[campo]().value.set(persona.id);
    this.frmCita[campo]().markAsTouched();
  }

  // Al editar solo mando lo que cambió
  private cambios(): Partial<CitaInput> {
    const valores = this.objCita();
    const datos: CitaInput = {
      paciente_id: valores.paciente_id,
      medico_id: valores.medico_id,
      fecha_hora: valores.fecha_hora.replace('T', ' ') + ':00',   // formato Y-m-d H:i:s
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
