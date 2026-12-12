// Données FICTIVES pour les tests et les captures d'écran de la messagerie.
import type { Conversation, ConversationResume, Correspondant } from '../api/types-messagerie';

export function correspondantFictif(
  n: number,
  remplacements: Partial<Correspondant> = {},
): Correspondant {
  const noms = ['FICTIF Analyste', 'FICTIF Superviseur', 'FICTIF Saisie', 'FICTIF Gestionnaire'];
  const structures = ['BUR-RB-MACRO', 'BUR-RB-SPEC', 'BUR-RB-INST', 'BUR-SD-SEC'];
  return {
    uuid: `compte-${n}`,
    identifiant: String(1000000 + n),
    nom_complet: noms[(n - 1) % noms.length],
    structure: structures[(n - 1) % structures.length],
    photo_url: null,
    moi: false,
    actif: true,
    ...remplacements,
  };
}

export function listeConversationsFictive(): ConversationResume[] {
  return [
    {
      uuid: 'conv-1',
      sujet: 'Note sur les risques macro-économiques 2027',
      correspondants: [correspondantFictif(2)],
      dernier_message: {
        extrait:
          'Je vous transmets la version annotée. Merci de vérifier les élasticités avant jeudi.',
        auteur: 'FICTIF Superviseur',
        cree_le: new Date().toISOString(),
        pieces_jointes: 2,
      },
      dernier_message_le: new Date().toISOString(),
      non_lus: 2,
      archivee: false,
    },
    {
      uuid: 'conv-2',
      sujet: 'Réunion du bureau',
      correspondants: [correspondantFictif(3), correspondantFictif(4)],
      dernier_message: {
        extrait: 'La réunion est déplacée à 10 heures, salle 2.',
        auteur: 'Vous',
        cree_le: '2026-12-10T08:15:00Z',
        pieces_jointes: 0,
      },
      dernier_message_le: '2026-12-10T08:15:00Z',
      non_lus: 0,
      archivee: false,
    },
  ];
}

export function conversationFictive(): Conversation {
  const moi = correspondantFictif(1, { moi: true });
  const autre = correspondantFictif(2);
  return {
    ...listeConversationsFictive()[0],
    participants: [
      { ...moi, a_tout_lu: true },
      { ...autre, a_tout_lu: true },
    ],
    messages: [
      {
        uuid: 'm1',
        auteur: moi,
        corps:
          'Bonjour,\nPouvez-vous relire la note sur les risques macro-économiques avant la réunion ?',
        cree_le: '2026-12-11T09:02:00Z',
        pieces_jointes: [],
      },
      {
        uuid: 'm2',
        auteur: autre,
        corps:
          'Je vous transmets la version annotée. Merci de vérifier les élasticités avant jeudi.',
        cree_le: '2026-12-12T07:40:00Z',
        pieces_jointes: [
          {
            uuid: 'p1',
            nom: 'note-risques-2027.pdf',
            type_mime: 'application/pdf',
            taille: 2_150_000,
            statut_analyse: 'SAIN',
          },
          {
            uuid: 'p2',
            nom: 'elasticites.xlsx',
            type_mime: 'application/vnd.ms-excel',
            taille: 340_000,
            statut_analyse: 'EN_ATTENTE',
          },
        ],
      },
    ],
    non_lus: 0,
    cree_le: '2026-12-11T09:02:00Z',
  };
}
