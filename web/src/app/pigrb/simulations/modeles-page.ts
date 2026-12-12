import { DatePipe } from '@angular/common';
import { Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { SimulationsService } from './simulations.service';

/** Modèles de transmission des chocs : liste (actifs puis archivés). */
@Component({
  selector: 'pg-modeles-page',
  imports: [DatePipe, RouterLink, Icone],
  templateUrl: './modeles-page.html',
  styleUrls: ['../donnees/donnees.scss', './simulations.scss'],
})
export class ModelesPage {
  private readonly service = inject(SimulationsService);

  protected readonly modeles = rxResource({ stream: () => this.service.modeles() });
}
