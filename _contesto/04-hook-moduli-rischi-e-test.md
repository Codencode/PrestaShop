// TODO <cnc> ========== ACCORPAMENTO UTENTI ========== DA ELIMINARE ALLA FINE =====

# Hook actionMergeCustomers, moduli, rischi e test

Contratto concordato: hook convenzionale con i soli ID sorgente e destinazione; ogni modulo decide come gestire i propri dati. Nomi consigliati per i parametri: `sourceCustomerId` e `targetCustomerId`. Nessun rapporto dei partecipanti, registro di compatibilità o protocollo aggiuntivo.

## Introduzione di actionMergeCustomers

Il nuovo hook **`actionMergeCustomers`** permette ai moduli esterni di trasferire i propri dati. La chiamata nel handler è ora predisposta come descritto nel documento 13; la registrazione nel catalogo e nel percorso di aggiornamento resta prevista in 5.1, prima dell'apertura del flusso Back Office.

Contratto minimo, con nomi consigliati:

- `sourceCustomerId` (`int`): cliente assorbito, il cui record verrà eliminato.
- `targetCustomerId` (`int`): cliente che rimane e riceve i dati collegati.

I parametri vengono passati nel normale array associativo degli hook PrestaShop, non come argomenti posizionali di una funzione globale. Esempio del contratto, non implementazione:

```php
$hookDispatcher->dispatchWithParameters('actionMergeCustomers', [
    'sourceCustomerId' => $sourceCustomerId,
    'targetCustomerId' => $targetCustomerId,
]);
```

Nel modulo: `hookActionMergeCustomers($params)`, con lettura dei due valori dall'array. Nessun identificatore operazione, elenco shop, ObjectModel, credenziale o rapporto aggiuntivo nel payload. Nessun valore di ritorno obbligatorio e nessuna conferma di avvenuto trasferimento richiesta al modulo.

Invocare l'hook una volta nel percorso di esecuzione, dopo i trasferimenti nativi e prima dell'eliminazione fisica del cliente sorgente e del commit. La sorgente è ancora leggibile; i moduli non devono assumere che le sue relazioni native siano ancora assegnate al vecchio ID. In B → A, `sourceCustomerId` è B e `targetCustomerId` è A.

Ogni modulo decide come trasferire, deduplicare o eliminare i propri dati e risponde della correttezza dei propri aggiornamenti. Il core non aggiorna genericamente le sue tabelle e non interpreta il valore restituito dal hook. Eventuali nuovi tentativi o effetti non transazionali vanno gestiti dal modulo, senza garanzia di esecuzione unica persistente offerta dal core. Non invocare il hook durante l'anteprima e non introdurre hook aggiuntivi di prevalidazione o notifica.

Pattern di riferimento:

- `src/Adapter/Discount/Update/DiscountDuplicator.php`: hook prima/dopo un'operazione con relazioni.
- `src/Adapter/Hook/HookDispatcher.php` e `src/Core/Hook/HookDispatcherInterface.php`: dispatch tramite servizio iniettato.
- `install-dev/data/xml/hook.xml`: catalogo dei hook da estendere; prevedere anche la registrazione nel meccanismo di aggiornamento della release.

## Errori e limiti transazionali

Comportamento verificato nel codice: `classes/Hook.php`, metodo `callHookOn()`, intercetta eccezioni generiche e in produzione può registrarle senza propagarle. Le eccezioni che implementano `ModuleErrorInterface` vengono invece rilanciate da questo metodo.

Perciò l'esecuzione del hook non certifica il successo di tutti i trasferimenti modulari. Mantenere la normale semantica PrestaShop senza controlli di esiti mancanti, valori di ritorno o partecipanti attesi. Un'eccezione che raggiunge la procedura viene gestita come errore e impedisce il commit nativo; un errore intercettato dal dispatcher resta soggetto al comportamento esistente, senza promessa di rilevamento aggiuntivo.

Riferimenti ulteriori: `src/Core/Module/Exception/ModuleErrorInterface.php` e `ModuleErrorException.php`.

Il rollback è garantibile solo per scritture transazionali sulla medesima connessione. Il codice legacy dei moduli può usare una connessione differente; API remote, file e sistemi esterni non partecipano alla transazione DBAL. La loro gestione resta responsabilità del modulo; il core non introduce orchestrazione, notifiche dopo commit o compensazioni per tali effetti.

Non presentare la presenza del hook come garanzia di atomicità o compatibilità di tutti i moduli. Considerare anche moduli disabilitati che lasciano dati nel database e moduli abilitati solo in alcuni negozi.

## Rilevamento delle tabelle con id_customer

Prevedere un servizio diagnostico che:

1. interroga lo schema del database corrente tramite introspezione DBAL;
2. limita la scansione alle tabelle dell'installazione, usando il prefisso configurato;
3. cerca la colonna esatta `id_customer`;
4. esclude dal rapporto delle tabelle residue quelle già classificate e gestite nativamente, comprese le tabelle dinamiche riconosciute;
5. mostra tabella, quantità di righe sorgenti ed eventuali vincoli, senza richiedere una dichiarazione di copertura ai moduli.

La classificazione nativa deve essere un registro esplicito, non una deduzione basata soltanto sul prefisso. Pattern di introspezione: `src/Core/ExtraProperty/Schema/ExtraPropertySchemaManager.php`, con `createSchemaManager()` e `introspectTable()`.

Nessun aggiornamento SQL automatico delle tabelle sconosciute. Una colonna con questo nome non descrive da sola la semantica della relazione o i conflitti. Il rilevamento non trova riferimenti chiamati diversamente, legami indiretti, e-mail, JSON o sistemi remoti; l'attribuzione al modulo resta indicativa senza una dichiarazione del proprietario.

Decisione concordata: mostrare nell'anteprima due elenchi separati, tabelle aggiuntive con `id_customer` non gestite dal core e moduli agganciati a `actionMergeCustomers` nel negozio corrente. Per le tabelle è ammesso il conteggio delle righe sorgenti, senza mostrarne i contenuti; per i moduli usare nomi e registrazioni native, distinguendo l'aggancio dall'attivazione effettiva. Nessun sistema di attestazione della copertura e nessuna anteprima richiesta ai moduli.

Gli elenchi aiutano l'operatore a individuare dati o moduli da verificare, ma non stabiliscono automaticamente chi possiede una tabella o quali dati siano coperti. La sola registrazione a `actionMergeCustomers` non certifica la compatibilità o la gestione completa del modulo. La scansione di `id_customer` non individua tutti i possibili riferimenti esterni.

## Modulo di prova da creare alla fine

Nella verifica finale creare un piccolo modulo di test, secondo gli standard PrestaShop, che installi una propria tabella MySQL/MariaDB con prefisso dell'installazione, campo `id_customer` e un dato di prova. Il modulo deve registrarsi a `actionMergeCustomers` e aggiornare le proprie righe dal `sourceCustomerId` al `targetCustomerId`, preservando contenuti e righe già appartenenti alla destinazione. Prevedere la pulizia della tabella alla disinstallazione.

Usarlo per verificare insieme rilevamento della tabella, presenza del modulo nell'elenco degli agganciati, assenza di effetti nell'anteprima e trasferimento effettivo durante l'accorpamento. Controllare anche modulo disabilitato/hook non agganciato: il core non deve aggiornare automaticamente la tabella. Non introdurre nuovi parametri o rapporti di esito per supportare il modulo. Attività pianificata nel sottostep 6.11 della roadmap; il modulo non è ancora implementato.

## Conferme obbligatorie

La checkbox indicata nel documento 01 è sempre obbligatoria e deselezionata all'apertura, anche se la scansione non trova tabelle residue. Validarla lato server senza introdurre un archivio dedicato delle conferme. La conferma non supera errori o conflitti bloccanti rilevati dal core, né eccezioni propagate alla procedura; il core non rileva tutti gli eventuali errori interni dei moduli.

Richiedere separatamente conferma della direzione sorgente → destinazione e della dismissione della sorgente. Dopo un cambio di account o del piano, rigenerare l'anteprima e richiedere nuovamente le conferme.

## Rischi e decisioni da discutere

- **Concorrenza:** rischio residuo accettato. Non modificare checkout, pagamenti o callback e non rilevare/bloccare automaticamente le operazioni in corso. Mantenere transazione e rivalidazione finale, con avviso e conferma obbligatoria del rischio. Eventuali lock interni non garantiscono il coordinamento con le scritture esterne alla procedura.
- **Anteprima obsoleta:** rivalidare il piano e bloccare cambiamenti rilevanti; un riepilogo precedente non autorizza trasferimenti diversi.
- **Volumi elevati:** stimare durata e quantità; evitare timeout e transazioni troppo lunghe. Un'esecuzione asincrona richiederebbe stato e ripresa dedicati, non una serie di accorpamenti parziali invisibili.
- **Accessi e privacy:** la destinazione accede allo storico sorgente. Verificare e-mail differenti, guest tracking, link storici e revoca delle sessioni.
- **Multistore:** consentire solo account con lo stesso `id_shop`, nel corrispondente contesto negozio singolo. Bloccare gruppi con condivisione clienti attiva, anche con ordini separati, ed eventuali relazioni fuori shop di entrambi gli account. Non filtrare una parte delle relazioni lasciando una sorgente dismessa con dati residui.
- **Prezzi e autorizzazioni:** gruppi, prezzi specifici e B2B possono modificare condizioni commerciali o privilegi; conflitti ambigui devono bloccare.
- **Eliminazione e tracciabilità:** eliminare fisicamente cliente sorgente e sessioni dopo il trasferimento; preservare le relazioni trasferite e usare il logger nativo per dipendente, data, shop e ID coinvolti. Nessuna nuova tabella o copia di anagrafica. Il log segue le impostazioni esistenti, non è uno stato transazionale e non garantisce ricostruzione dell'esito dopo risposta persa. Non promettere un annullamento automatico dopo nuove attività sulla destinazione.
- **Notifiche:** nessuna conversione account o e-mail di benvenuto implicita; definire esplicitamente eventuali comunicazioni sull'accorpamento.

## Test da prevedere in implementazione

| Area | Casi principali |
|---|---|
| Identità | Quattro combinazioni guest/registrato, e-mail uguali/diverse, inversione della direzione, stesso ID, account inesistenti/eliminati/disattivati |
| Dati | Ogni tabella del documento 03, relazioni indirette, ID conservati, dati destinazione invariati, indirizzi storici trasferiti e campi del record `customer` sorgente eliminati, comprese note e consensi, senza copiarli sulla destinazione |
| Conflitti | Gruppi duplicati, prezzi identici/divergenti, limiti coupon, profili e ruoli B2B, valori extra assenti/default/espliciti |
| Moduli | Due soli parametri interi e direzione corretta, hook senza moduli, modulo che trasferisce i propri dati, nessun ritorno obbligatorio, eccezione propagata/intercettata secondo il dispatcher, moduli disabilitati, connessione diversa e sistemi esterni |
| Anteprima e diagnostica | Conteggi nativi senza dettaglio record, tabelle residue senza contenuti, elenco moduli agganciati nel negozio corrente distinto dalla copertura; nessuna attribuzione automatica tabella/modulo, nessuna invocazione del hook, conferme obbligatorie e azione finale non disponibile con conflitti |
| Transazioni | Rollback a ogni fase, doppio invio, mancata rielaborazione di una sorgente già eliminata dopo risposta persa e rivalidazione finale; verifica del logging dopo commit e della conferma obbligatoria del rischio concorrente, senza garanzia di blocco di checkout o callback |
| Sicurezza | Permessi dei due clienti/negozi, CSRF, conferme mancanti, richiesta manipolata, blocco demo, revoca accessi sorgente |
| Multistore | Successo nello stesso shop con clienti non condivisi; rifiuto di `id_shop` diversi, contesto gruppo/tutti i negozi o negozio corrente diverso; rifiuto dei clienti condivisi anche con ordini separati o senza ordini; rifiuto di relazioni fuori shop, anche residue da precedenti configurazioni; rivalidazione dopo modifica delle impostazioni |
| Interfaccia | Unico pulsante nella scheda, selezione, inversione, anteprima, conflitti, checkbox e riepilogo; nessuna azione nell'elenco |
| Front Office | Ordini, fatture, resi, carrelli, guest tracking e link storici dopo il trasferimento; download digitali della destinazione registrata, coerenza delle chiavi di ordini/carrelli e comportamento dei vecchi link secondo il documento 08 |

Riferimenti per la futura copertura:

- `tests/Integration/Behaviour/Features/Scenario/Customer/customer_management.feature` e `search_customers.feature`.
- `tests/Integration/`: integrità dei trasferimenti, rollback e collaborazione fra connessioni.
- `tests/Unit/`: regole di conflitto e validazione del piano.
- `tests/UI/campaigns/functional/BO/04_customers/01_customers/`: flusso Back Office; `11_transformGuestToCustomer.ts` per distinguere la conversione guest.
- `tests/Integration/Core/ExtraProperty/`: riferimenti per il sottosistema dei campi aggiuntivi.

Questi test sono proposti per l'implementazione; durante l'analisi e la redazione dei documenti non sono stati creati né eseguiti.
