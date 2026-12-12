# Contesto della PR: rigenerazione delle miniature in batch

Lo stato delle verifiche, i comandi e gli esiti sono mantenuti esclusivamente in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md); non duplicarli qui. Per la consultazione funzionale usare [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md).

**Aggiornamento documentale storico del 12 dicembre 2026:** la [review indipendente](06_CODE_REVIEW_2026-12-12.md) esamina l'intera PR dalla base all'HEAD `fab052f6d4d2625b55c9ce486865af199b1e6a28` e registra quattro interventi approvati, non implementati. Lo [storico dell'11 dicembre](05_REFACTORING_2026-12-11.md) resta integralmente conservato, senza valore di approvazione al merge. L'attività corrente modifica soltanto `_contesto/`; nessuna implementazione, esecuzione o operazione Git di scrittura è autorizzata. Step 7 aperto; step 8 non avviato. La precedente eccezione sui commit riportata sotto è esclusivamente storica e non si estende ai nuovi interventi.

## Eccezione autorizzata per I1–I4 — 12 dicembre 2026

L'utente ha autorizzato l'implementazione completa e sequenziale dei quattro interventi del documento 06, con staging e un commit dedicato per intervento, dopo revisione statica e aggiornamento documentale. Questa autorizzazione supera il limite della precedente attività soltanto documentale, conservata sopra come storico. Non autorizza test, build, prove funzionali, push, amend, rebase o squash; non modifica la regola permanente. Step 7 aperto; step 8 non avviato.

## Modalità operativa permanente

Staging e creazione dei commit sono esclusivamente dell'utente. Codex lascia le modifiche nel working tree, senza staging o commit, e non effettua push, squash, rebase o amend. Suggerisce un titolo di commit in italiano e si ferma per revisione. Non esegue test, build o verifiche funzionali salvo esplicita autorizzazione dell'utente. Questa regola sostituisce le precedenti istruzioni di commit automatici.

## Riferimento del progetto

**Eccezione autorizzata per i nove refactoring:** l'utente ha approvato l'implementazione completa, in sequenza frontend → backend → controller, autorizzando staging e tre commit dedicati con titoli in italiano. Ogni gruppo include revisione statica e aggiornamento documentale. L'eccezione riguarda soltanto questa attività: niente test/build, push, amend, rebase o squash; step 7 aperto e step 8 non avviato.

- Root: `D:/cms/Prestashop/_Github/PrestaShop-dev`.
- Base sorgente e destinazione PR: `develop`; commit sorgente analizzato `61a8cbef88aaecd49b7317a0add100785577ebf5`.
- Branch di sviluppo: `improvement/batch-thumbnail-regeneration`.
- Documentazione iniziale: 10 dicembre 2026. HEAD documentale storico `16f83b81985e2b54c48becfcc6ec82a2c7b125fc`, allora differente dalla base per i soli documenti.
- Percorsi relativi alla root, salvo indicazione diversa.

## Aggiornamenti progettuali approvati

- **Run precedente dopo refresh:** conflitto di avvio con `cancellableRunId` solo per una prenotazione batch attiva dello stesso impiegato identificata sotto lock. Conferma tramite `ConfirmModal` e endpoint/CQRS cancel esistenti, nuova verifica di run e proprietario lato server. Modifiche alle immagini conservate, avvio successivo solo manuale. Lock fisico occupato: conflitto generico senza letture non protette; anche cancel può trovare un batch nel frattempo iniziato e fallire con 409. Nessun reset forzato, heartbeat, storage browser o nuova persistenza.
- **UI del cancel precedente:** riusa `cancelling`, disabilita il form fino all'esito e poi lo ripristina; notifiche native, successo soltanto per lo stesso run confermato `cancelled`. Non apre né aggiorna il progresso. Gli eventi iniziali di cancel sono nel `try`; arresto ordinario durante rigenerazione invariato.
- **Reset e uscita dalla pagina:** prima di una nuova apertura, `showPhase()` ripristina entrambe le etichette; barra, contatori, ARIA, messaggi e pulsanti tornano allo stato iniziale. Handler locale `beforeunload` da `started` a `settled`, anche durante cancel precedente, senza rimuovere i listener altrui. Anche `started` di start è nel `try`, così gli errori iniziali attraversano il `finally`.
- **Limiti browser:** testo e lingua del dialogo dipendono dal browser; serve interazione precedente e non tutte le chiusure, soprattutto mobile, emettono l'evento. Nessun blocco forzato, salvataggio o annullamento automatico all'uscita.
- **Rifiniture del flusso:** `phaseStarted` distingue la richiesta successiva dal checkpoint concluso; la lingua predefinita è risolta una volta nel batch placeholder. Messaggi HTTP specifici per fase con codici prioritari, dettagli nei log, nessun parsing delle traduzioni. Eliminata la classe inerte `btn-confirm-form`; flusso `ConfirmModal`, shop rappresentativo e contratto run/progressivi conservati. Regex non ottimizzate senza beneficio misurato; asimmetria demo sincrona preesistente fuori scope.

## Obiettivo e motivazione

Nella base precedente alla PR la rigenerazione BO avviene in una sola richiesta sincrona. Su cataloghi grandi può superare i timeout PHP o HTTP e non fornisce avanzamento né interruzione controllata.

La PR deve distribuire il lavoro su richieste AJAX sequenziali, prendendo come riferimento l'importazione CSV effettivamente attiva. Privilegiare semplicità, codice condiviso, convenzioni upstream e minimo impatto; non trasformare la funzionalità in un sistema generico di job.

## Principi guida concordati

Da rispettare durante tutte le attività:

- **KISS:** massima semplicità implementativa.
- **DRY:** massimo riutilizzo del codice esistente, senza duplicazioni.
- **YAGNI:** nessuna funzionalità o complessità non strettamente necessaria.
- Rispettare standard, convenzioni e pattern architetturali di PrestaShop.
- Preferire soluzioni e componenti già adottati nel core.
- Ridurre al minimo l'impatto sul codice esistente e preservare la retrocompatibilità.
- Evitare astrazioni premature e overengineering.
- Non effettuare refactoring non strettamente necessari.
- Non estendere lo scope senza preventiva approvazione.

Ogni nuova classe, servizio, metodo o dipendenza deve avere una giustificazione concreta. Il piano non è immutabile: segnalare e valutare eventuali opportunità di semplificazione **prima di procedere**, senza introdurle silenziosamente o considerare obbligatorie tutte le classi proposte.

## Gestione delle traduzioni (step 5–7)

Tutti i testi destinati all’utente nel Back Office devono essere traducibili mediante il sistema nativo di PrestaShop, con i domini appropriati e riutilizzando le stringhe esistenti quando semanticamente equivalenti. I messaggi tecnici interni possono rimanere in inglese; non esporre indiscriminatamente dettagli delle eccezioni al browser. Seguire i pattern del core e mantenere la separazione delle responsabilità, senza introdurre dipendenze dal traduttore nel processore o nello storage se non necessarie. Applicare il requisito negli step 5–6 e verificarlo nello step 7.

## Strategia dei test concordata

Ogni step di implementazione (2–6) include creazione o aggiornamento dei soli test automatici realmente necessari a verificare funzionalità introdotte e prevenire regressioni concrete. Preferire l'estensione dei test esistenti. Non rinviarne la preparazione allo step 7, ma non perseguire una percentuale di copertura né trasformare gli elenchi di rischi in una matrice obbligatoria di test.

Applicare anche ai test KISS, DRY, YAGNI, standard PrestaShop e massimo riutilizzo di suite, fixture, helper e strumenti disponibili. Scegliere test semplici, mirati e manutenibili su comportamenti osservabili e casi limite con rischio concreto. Evitare duplicazioni fra livelli, mock eccessivamente articolati, infrastrutture/astrazioni dedicate non necessarie e dettagli interni senza impatto funzionale. Non modificare API o produzione soltanto per facilitare un test; scegliere un solo livello adeguato quando sufficiente, anche di integrazione se indispensabile.

Codex effettua una revisione statica del codice e dei test; **non esegue autonomamente test automatici o verifiche funzionali**, nemmeno allo step 7. L'utente li esegue manualmente. Per ogni step fornire comandi esatti ricavati dalle configurazioni effettive, directory di lavoro e prerequisiti; per le verifiche manuali indicare azioni e risultati attesi. Non inventare comandi per test non ancora definiti. L'autorizzazione a implementare uno step non equivale ad autorizzare l'esecuzione dei test.

Documentare separatamente: test previsti ma non creati; test creati/aggiornati e revisionati staticamente; test ancora da eseguire; test effettivamente eseguiti, con comando, esito ed evidenza disponibile. Una revisione statica non dimostra che un test passi. Registrare i riscontri dell'utente distinguendo esiti verificabili da risultati soltanto riferiti; non dichiarare mai superato un test non eseguito. Separare lavoro implementato e validazione pendente.

Lo step 7 completa soltanto la copertura necessaria e la revisione finale, prepara le verifiche complessive e raccoglie gli esiti delle esecuzioni dell'utente. Nessun ampliamento o ripetizione senza una ragione concreta di rischio o regressione.

## Come leggere le affermazioni

- **Verificato**: comportamento osservato nel sorgente locale, documentato nell'analisi tecnica; non implica una prova runtime.
- **Concordato**: requisito o direzione accettata nella conversazione.
- **Proposto**: dettaglio progettuale del piano, ancora da confermare nel codice durante lo sviluppo.
- **Da verificare**: limite o scelta non risolta; non presentarla come implementata o garantita.

## Requisiti funzionali concordati

- Una richiesta di elaborazione alla volta, con batch di dimensione adattiva.
- Avanzamento visibile e possibilità di interrompere dopo il batch corrente; nessun rollback.
- Preservare selezione dei domini e dei tipi immagine, generazione dei mancanti, formati configurati, dimensioni e `imageFitment`.
- Preservare filigrane, hook e immagini sostitutive per le lingue.
- Preservare l'eliminazione preventiva: per ciascun dominio selezionato, cancellazione prima della generazione, senza convertirla in sostituzione progressiva.
- Suddividere anche cancellazione, filigrana e placeholder: non lasciare una fase lunga in una sola richiesta.
- Evitare rigenerazioni, cancellazioni e hook ripetuti a ogni batch.
- Impedire esecuzioni concorrenti e duplicati del protocollo, senza promettere esecuzione esattamente una volta dopo un arresto anomalo.
- Preservare comportamento sincrono del comando CQRS e della CLI.
- Usare inizialmente una singola immagine sorgente con tutti i tipi/formati interessati come unità di generazione e una singola immagine con tutti i moduli previsti come unità di filigrana. Preservare ordine e modalità delle invocazioni e i controlli temporali sincroni esistenti.

## Decisioni e motivazioni

| Stato | Decisione | Motivazione |
|---|---|---|
| Concordato | Eliminazione preventiva nella prima PR; sostituzione progressiva rimandata. | Riduce cambiamenti semantici, problemi di hook, cleanup e ripresa. |
| Concordato | Riutilizzare primitive e componenti esistenti, evitando nuove astrazioni generiche. | Coerenza upstream e minore rischio di regressioni. |
| Concordato | Conservare contesto, analisi e piano nella documentazione dedicata, con un registro unico delle verifiche. | Riprendere in nuove chat senza perdere contesto né duplicare gli esiti. |
| Approvato | Cache filesystem dedicata senza scadenza fisica degli elementi attivi; prenotazione con scadenza logica dopo 15 minuti di inattività e lock Symfony. | Evita la scadenza indipendente delle liste; cleanup esplicito, senza tabella, cron o nuovo comando. |
| Approvato | Una sola rigenerazione attiva per installazione, condivisa da BO e CLI. | File condivisi; evita il calcolo delle sovrapposizioni fra domini, tipi e shop. |
| Approvato | Nessun file manifest dedicato; due elenchi separati in cache al massimo per il dominio corrente: originali e file da cancellare nella directory principale. | Stato ridotto e cleanup semplice; le liste rimangono logicamente un manifest e hanno costo di deserializzazione lineare. |
| Approvato | Cursore SQL per `id_image` e massimo iniziale per i prodotti. | Evita liste complete e query con offset crescente. |
| Concordato | Singola immagine sorgente con tutti i tipi e formati; singola immagine anche per la filigrana. | Aderenza al comportamento prodotti attuale, cursori/contatori più semplici, riutilizzo e minore manutenzione. |
| Approvato | Riutilizzare il calcolatore CSV con minimo uno e reset per fase; budget server iniziale di cinque secondi, controllato tra immagini. | Adattamento del numero di immagini senza introdurre sottocursori preventivi; il budget non è un limite rigido per la singola immagine. |
| Approvato | Barra della fase corrente e messaggi coerenti con il CSV. | Evita una percentuale globale basata su pesi arbitrari. |
| Approvato | Correggere validazione del form e cancellazioni fallite nella stessa PR. | Necessario perché la conclusione del processo sia attendibile. |

Le proposte residue dell'ultima revisione sono state approvate dall'utente: costituiscono il riferimento per lo sviluppo, non API già esistenti o funzionalità implementate. Non restano approvazioni progettuali pendenti; restano le verifiche e i rischi documentati. Il piano può essere semplificato quando emergono opportunità concrete, da segnalare e valutare prima di procedere secondo i principi guida.

**Alternative conservate:** la suddivisione sorgente/tipo o sorgente/tipo/formato e quella della filigrana per immagine/modulo sono state valutate per limitare il lavoro prima del controllo temporale. Non sono la soluzione iniziale: valutarle soltanto se sviluppo e verifiche mostrano una necessità concreta, documentando evidenze e impatto prima di modificare il piano. I controlli temporali del percorso sincrono rimangono invariati.

Approfondimento progettuale del 10 dicembre 2026, **approvato e completato**:

- Stato e lock sotto `var/cache/thumbnail_regeneration/`, indipendenti da ambiente/kernel; un solo record corrente, risposta terminale conservata logicamente per 15 minuti. Pulizia delle liste a fine dominio/termine e del pool al nuovo avvio autorizzato; nessun timer o cron. Se il sito non riceve altre richieste, i residui scaduti possono restare su disco fino al successivo avvio.
- Registrare un batch iniziato prima degli effetti; non rigiocare batch incerti. I duplicati sono riconosciuti per l'esecuzione corrente; non mantenere uno storico illimitato. Stato mancante non autorizza una continuazione o una ricostruzione delle liste.
- Controllare prima dei batch contesto shop, otto configurazioni core individuate, tipi selezionati e lingue. Non tentare di congelare la configurazione arbitraria dei moduli o i file sorgente.
- Nuove azioni attraverso tre piccoli comandi/handler CQRS (avvio, batch, annullamento), con un solo risultato tipizzato condiviso. È una revisione della preferenza iniziale per l'iniezione diretta del processore: le istruzioni `.ai/Component/Controller/CONTEXT.md` richiedono il bus per le scritture. Nessun nuovo aggregato o framework di job.
- Protezione nel gestore completo; valutare un ultimo argomento opzionale per la dipendenza di storage, preservando la costruzione diretta esistente. La garanzia di esclusione copre i servizi configurati tramite DI/bus, non istanze legacy costruite manualmente o upload/modifiche esterni.

Riferimenti alle evidenze e ai limiti sono nella sezione 8 dell'analisi tecnica. I valori temporali approvati sono costanti interne, non nuove impostazioni BO.

**Decisione aggiornata nel consolidamento:** budget server cooperativo di cinque secondi monotoni, almeno una unità se c'è lavoro e non vi sono altri errori; controllo prima delle unità successive e checkpoint normale quando il tempo obiettivo è trascorso. Eliminati dal batch calcolo del residuo PHP, margine di quattro secondi e timeout prima della prima unità. Controlli temporali sincroni invariati. Nello step 6 il client misurerà la richiesta nel browser e riutilizzerà `ImportBatchSizeCalculator` senza modificarlo, sulle unità effettive; `durationMs` server non equivale alla durata HTTP completa.

**Garanzie precisate:** cache illeggibile può diventare cache miss per comportamento Symfony. Una continuazione senza record è sempre rifiutata; non sono garantite distinzione fra corruzione/assenza né conservazione della prenotazione dopo perdita dello stato. Un nuovo avvio esplicito è distinto dalla ripresa: nessun retry automatico di avvio o ricostruzione delle liste. Duplicati terminali restituiscono lo stato concluso per il progressivo corrente o quello immediatamente successivo, senza effetti; altri progressivi restano invalidi. Contatori terminali dopo annullamento/arresto anomalo descrivono l'ultimo checkpoint confermato, mai effetti incerti.

## Scope della prima PR

- Orchestrazione AJAX, stato temporaneo, proprietà dell'esecuzione, lock e numerazione delle richieste.
- Batch di tutte le fasi, cursori stabili e contatori.
- Primitive di elaborazione condivise con il percorso sincrono.
- Modale, dimensionamento adattivo, interruzione cooperativa e gestione degli errori.
- Verifica della validità del form/CSRF e degli esiti della cancellazione.
- Test mirati, verifiche manuali e revisione della retrocompatibilità.

## Esclusioni

- Sostituzione progressiva, file temporanei per pubblicazione atomica e revisione del contratto degli hook.
- Pulizia generale degli orfani o dei tipi immagine già eliminati.
- Worker, code, esecuzione in background e batch paralleli.
- Job durevoli, storico, ripresa precisa garantita dopo chiusura del browser o perdita della cache.
- Generalizzazione o migrazione del motore di importazione CSV.
- Trasformazione della rigenerazione in un'operazione filtrata per shop.
- Nuova politica generalizzata di prosecuzione dopo errori sulle immagini.

## Vincoli e indicazioni per lo sviluppo

- Basarsi esclusivamente sul codice del `develop` locale; verificare nuovamente le evidenze se cambia commit.
- Leggere `AGENTS.md` e i contesti `.ai/` pertinenti. Seguire le convenzioni upstream; non applicare automaticamente convenzioni di progetti cliente.
- Controller sottili; elaborazione nei servizi. Conservare il comando CQRS esistente e la sua firma, senza convertirlo in un comando che esegue soltanto un batch.
- Mantenere i metodi pubblici esistenti del rigeneratore nel percorso sincrono reale, delegando alle primitive comuni. Non basta lasciarli formalmente presenti ma inutilizzati.
- Non duplicare resize, selezione dei file o gestione dei placeholder in implementazioni parallele.
- Non modificare la selezione dei moduli watermark o sostituire automaticamente l'invocazione diretta con `Hook::exec()`.
- Conservare il contesto iniziale tra richieste; il filesystem resta globale e condiviso tra shop.
- Non assumere che `file_exists()` certifichi l'integrità di una miniatura o che i moduli siano idempotenti.
- Non promettere assenza assoluta di timeout: un singolo resize o hook può essere costoso.
- Rendere esplicite le differenze intenzionali: errore per rigenerazione concorrente, errori di cancellazione finalmente rilevati, rifiuto di form non validi.
- Nomi e organizzazione delle classi restano indicativi; soluzioni e valori approvati sono il riferimento da verificare nello sviluppo, non un obbligo di introdurre componenti superflui. Motivare e valutare prima di procedere eventuali semplificazioni.

## Gestione della documentazione

Questi file sono temporanei, devono rimanere aggiornati e non devono entrare nella PR definitiva. Non modificare `.gitignore` o `.git/info/exclude` per nasconderli. Rimuovere `_contesto/` solo come ultima attività dello step 8, trasferendo prima le informazioni utili nella descrizione della PR.

Contesto, analisi e piano conservano principi e decisioni; il riferimento funzionale descrive il comportamento. Registrare esclusivamente in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md) copertura, stato, esecuzioni ed evidenze, senza attribuire a una revisione statica il valore di una prova runtime.
