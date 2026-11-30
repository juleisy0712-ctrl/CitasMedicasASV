import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { HttpErrorResponse } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { form, FormField, FormRoot, required, RootFieldContext, validate } from '@angular/forms/signals';
import { CambioPassword, UsuarioService } from '../../../shared/services/usuario-service';
import { mensajeError } from '../../../shared/helpers/mensaje-error';
import { DialogoGeneral } from '../dialogo-general/dialogo-general';

const PATRON_SEGURO = /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,64}$/;

/** Cambio de la contraseña propia (RF-05, ruta /changePassw). */
@Component({
  imports: [MatCardModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatIconModule,
    MatDialogModule, FormRoot, FormField],
  selector: 'app-frm-cambiar-password',
  styleUrl: './frm-cambiar-password.css',
  templateUrl: './frm-cambiar-password.html',
})
export class FrmCambiarPassword {
  private readonly srvUsuario = inject(UsuarioService);
  private readonly dialog = inject(MatDialog);

  readonly mostrar = signal(false);
  readonly errorActual = signal('');

  objCambio = signal<CambioPassword>({
    password_actual: '',
    password_nueva: '',
    password_confirmacion: '',
  });

  frmCambio = form(this.objCambio, (s) => {
    required(s.password_actual, { message: 'La contraseña actual es requerida' });

    required(s.password_nueva, { message: 'La nueva contraseña es requerida' });
    validate(s.password_nueva, (c: RootFieldContext<string>) =>
      !c.value() || PATRON_SEGURO.test(c.value())
        ? null
        : { kind: 'pattern', message: 'Al menos 8 caracteres, con mayúscula, minúscula, número y símbolo (#$@*)' });
    validate(s.password_nueva, (c: RootFieldContext<string>) =>
      !c.value() || c.value() !== this.objCambio().password_actual
        ? null
        : { kind: 'igual', message: 'Debe ser distinta de la contraseña actual' });

    required(s.password_confirmacion, { message: 'Confirme la nueva contraseña' });
    validate(s.password_confirmacion, (c: RootFieldContext<string>) =>
      !c.value() || c.value() === this.objCambio().password_nueva
        ? null
        : { kind: 'distinta', message: 'No coincide con la nueva contraseña' });
  }, {
    submission: {
      action: async () => {
        this.errorActual.set('');
        try {
          await firstValueFrom(this.srvUsuario.cambiarPassword(this.objCambio()));
          this.objCambio.set({ password_actual: '', password_nueva: '', password_confirmacion: '' });
          this.frmCambio().reset();
          this.alertar('check', 'Su contraseña se cambió correctamente.');
        } catch (error) {
          // La contraseña actual incorrecta se muestra junto a su campo
          const errores = error instanceof HttpErrorResponse ? error.error?.errors : null;
          if (errores?.password_actual) {
            this.errorActual.set(errores.password_actual);
          } else {
            this.alertar('error', mensajeError(error, 'No se pudo cambiar la contraseña.'));
          }
        }
      }
    }
  });

  private alertar(icono: string, texto: string): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      minWidth: '18rem',
      maxWidth: '24rem',
      data: { icono, texto, textoAceptar: ' Aceptar ' },
    });
  }
}
