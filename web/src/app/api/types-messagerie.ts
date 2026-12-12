// Types de la messagerie tirés du contrat (messagerie.ts généré depuis contrats/messagerie.openapi.yaml,
// à ne pas modifier à la main) : npx openapi-typescript ../contrats/messagerie.openapi.yaml -o src/app/api/messagerie.ts
import type { components } from './messagerie';

type Schemas = components['schemas'];

export type Correspondant = Schemas['Correspondant'];
export type ConversationResume = Schemas['ConversationResume'];
export type Conversation = Schemas['Conversation'];
export type MessageConversation = Schemas['Message'];
export type PieceJointe = Schemas['PieceJointe'];
export type Boite = 'toutes' | 'non_lues' | 'archivees';
