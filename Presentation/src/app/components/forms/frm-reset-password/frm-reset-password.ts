import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { firstValueFrom } from 'rxjs';
import { form, FormField, FormRoot, required, RootFieldContext, validate } from '@angular/forms/signals';
import { UsuarioService } from '../../../shared/services/usuario-service';
import { mensajeError } from '../../../shared/helpers/mensaje-error';

const PATRON_SEGURO = /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,64}$/;

interface ResetDialogData {
  usuario_id: number;
  nombre: string;
}

/**
 * Reseteo de contraseña por el Admin (RF-05 CA-5). Se usa desde los catálogos
 * de médicos, pacientes y administrativos. Devuelve true si se reseteó.
 */
@Component({
  imports: [MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule,
    MatIconModule, FormRoot, FormField],
  selector: 'app-frm-reset-password',
  templateUrl: './frm-reset-password.html',
})
export class FrmResetPassword {
  private readonly srvUsuario = inject(UsuarioService);
  private readonly dialogRef = inject(MatDialogRef<FrmResetPassword, boolean>);
  readonly data = inject<ResetDialogData>(MAT_DIALOG_DATA);
  readonly errorServidor = signal('');

  objReset = signal({ password: '' });

  frmReset = form(this.objReset, (s) => {
    required(s.password, { message: 'La contraseña temporal es requerida' });
    validate(s.password, (c: RootFieldContext<string>) =>
      !c.value() || PATRON_SEGURO.test(c.value())
        ? null
        : { kind: 'pattern', message: 'Al menos 8 caracteres, con mayúscula, minúscula, número y símbolo (#$@*)' });
  }, {
    submission: {
      action: async () => {
        this.errorServidor.set('');
        try {
          await firstValueFrom(this.srvUsuario.resetPassword(this.data.usuario_id, this.objReset().password));
          this.dialogRef.close(true);
        } catch (error) {
          this.errorServidor.set(mensajeError(error, 'No se pudo resetear la contraseña.'));
        }
      }
    }
  });

  /** Genera una contraseña temporal que cumple las reglas. */
  generar(): void {
    const grupos = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '#$@*'];
    const azar = (texto: string) => texto[Math.floor(Math.random() * texto.length)];
    const caracteres = [
      ...grupos.map(azar),
      ...Array.from({ length: 6 }, () => azar(grupos.join(''))),
    ].sort(() => Math.random() - 0.5);

    this.frmReset.password().value.set(caracteres.join(''));
    this.frmReset.password().markAsTouched();
  }
}
