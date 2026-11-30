import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatIconModule } from '@angular/material/icon';

@Component({
  imports: [MatIconModule, RouterLink],
  selector: 'app-error404-component',
  styleUrl: './error404-component.css',
  templateUrl: './error404-component.html',
})
export class Error404Component {}
