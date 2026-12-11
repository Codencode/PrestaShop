# Contesto della PR: rigenerazione delle miniature in batch

## Reset del progresso e avviso nativo di abbandono — aggiornamento approvato

La nuova rigenerazione ripristina entrambe le etichette della fase, barra, contatori, ARIA, messaggi e pulsanti prima di aprire il progresso, riusando `showPhase()` anche senza dominio. Durante un'operazione del regenerator, compreso cancel del run precedente, un listener locale `beforeunload` richiede l'avviso nativo; viene rimosso all'inizio di `settled` in ogni esito senza rimuovere listener di altri componenti. `started` di `start()` è ora dentro il `try`, come in cancel, affinché errori iniziali attraversino il `finally`. L'annullamento precedente continua senza popup di progresso e senza aggiornarne gli indicatori. Nessun backend, protocollo, lock, evento o utility condivisa modificato.

Il browser controlla testo/lingua e disponibilità del dialogo; servono un'interazione precedente e il supporto della piattaforma. Non è garantito l'avviso in tutte le chiusure, soprattutto su mobile; nessun blocco forzato, annullamento automatico o salvataggio all'uscita. Test frontend adeguato ma non eseguito; verifiche BO pendenti nel piano. Modalità permanente su staging/commit e divieto di esecuzioni autonome invariati.

## Modalità operativa permanente — precedenza sulle indicazioni storiche

Da questa consegna, staging e creazione dei commit sono esclusivamente dell'utente. Codex lascia le modifiche nel working tree, senza staging o commit, e non effettua push, squash, rebase o amend. Suggerisce un titolo di commit in italiano, consegna comandi e verifiche e si ferma per revisione. Non esegue test, build o verifiche funzionali salvo esplicita autorizzazione dell'utente. Questa disposizione sostituisce tutte le precedenti autorizzazioni/istruzioni di commit automatici riportate nei documenti, che rimangono soltanto come storico.

Correzione approvata dopo la prova BO di `a8325c2cc108`: l'annullamento del run precedente deve usare notifiche native, senza aprire/aggiornare il progresso. Riutilizzato `cancelling`, form disabilitato fino all'esito e poi ripristinato; successo soltanto dopo conferma server per il run esatto. Eventi iniziali di cancel nel `try`, nessuna nuova astrazione o modifica backend. Comportamento dell'arresto durante una rigenerazione invariato. Test frontend aggiornati ma non eseguiti; build e verifica BO ancora dell'utente.

## Recupero dell'annullamento dopo refresh — decisione approvata

L'11 dicembre 2026 l'utente ha segnalato durante una prova BO la perdita della possibilità di annullare il run dopo il refresh: la prenotazione resta correttamente attiva e il nuovo avvio restituisce conflitto. Implementata l'estensione opzionale `cancellableRunId` del solo conflitto di avvio, per un run batch attivo dello stesso impiegato identificato sotto lock. Conferma tramite `ConfirmModal`, annullamento mediante endpoint e CQRS esistenti, nuova verifica di run/proprietario sul server. Modifiche alle immagini conservate; successivo avvio esclusivamente manuale.

Accettato il limite del lock fisico occupato: nessuna lettura dello stato senza lock, nessuna conferma disponibile in quel momento e nessun retry automatico. Anche il cancel può trovare un batch nel frattempo iniziato e fallire con 409. Nessun reset del lock, heartbeat, storage browser o persistenza aggiuntiva. Proprietà, permessi, demo, CSRF, scadenze e protezione dai run sostituiti conservati. Test mirati aggiornati, soltanto revisione statica; verifiche dell'utente ancora pendenti nel piano. Nessuna ulteriore attività della roadmap autorizzata in questa consegna.

## Riferimento e stato

- Repository: `D:/cms/Prestashop/_Github/PrestaShop-dev`.
- Branch analizzato: `develop`.
- Branch di destinazione della PR: `develop`.
- Branch di sviluppo: `improvement/batch-thumbnail-regeneration`.
- Commit analizzato: `61a8cbef88aaecd49b7317a0add100785577ebf5`.
- Documentazione iniziale: 10 dicembre 2026.
- Verifica storica prima delle modifiche sorgente: HEAD di sviluppo `16f83b81985e2b54c48becfcc6ec82a2c7b125fc`, allora differente dal commit analizzato soltanto per i quattro documenti; `develop` a `61a8cbef88aaecd49b7317a0add100785577ebf5`. Per la consegna corrente vedere stato e roadmap.
- Stato dopo le verifiche di `eb7c31cdd69`, prima delle correzioni della revisione globale: approfondimento approvato; step 2–6 implementati e revisionati staticamente, inclusa rifinitura `eb7c31cdd69`. Ultime esecuzioni per file comunicate dall'utente: 37 test PHP superati, 164 asserzioni e 4 test frontend (41 complessivi), nessun errore o fallimento. Rotte e servizi Symfony verificati; dettagli, warning e storico in `03_IMPLEMENTATION_PLAN.md`, sezione «Esiti delle verifiche dopo `eb7c31cdd69`». Build, cache clear, verifiche funzionali/manuali e prestazionali pendenti; validazione funzionale non completata. Step 7 non avviato.
- Dipendenze: verifica del 10 dicembre 2026 conclusa con 286 versioni installate corrispondenti al lockfile, senza pacchetti mancanti o aggiuntivi; precedente disallineamento risolto dall'aggiornamento dell'utente.
- Tutti i percorsi dei documenti sono relativi alla root del repository, salvo diversa indicazione.

Leggere prima [00_ROADMAP.md](00_ROADMAP.md), poi questo file, [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md) e [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md).

## Obiettivo e motivazione

La rigenerazione BO attuale avviene in una sola richiesta sincrona. Su cataloghi grandi può superare i timeout PHP o HTTP e non fornisce avanzamento né interruzione controllata.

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

Ogni step di implementazione (2–6) include creazione o aggiornamento dei soli test automatici realmente necessari a verificare funzionalità introdotte e prevenire regressioni concrete. Preferire l'estensione dei test esistenti. Non rinviarne la preparazione allo step 7, ma non perseguire una percentuale di copertura né trasformare gli elenchi di rischi in una matrice obbligatoria di test. Il consolidamento degli step 2–4 è concluso; i test mirati sono stati eseguiti dall'utente.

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
| Concordato | Prima di implementare, conservare analisi e piano in questi quattro documenti. | Riprendere in nuove chat senza perdere contesto. |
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

## Gestione di questa documentazione

**Revisione globale e correzioni successive:** revisione indipendente del diff sorgente completo fino a `27c6a435b2d`, con esito positivo e complessità giudicata proporzionata ai requisiti; maturità statica sufficiente alla futura validazione funzionale, non al merge senza verifiche. Applicate soltanto le correzioni approvate: evento locale `phaseStarted` dopo avvio della richiesta, fase/dominio successivi con barra indeterminata e nessun contatore ereditato; lingua predefinita risolta una volta per batch placeholder usando il valore già letto nello scope e il parametro opzionale della primitiva. Percorso sincrono e contratti AJAX invariati. Regex non ottimizzate: eliminare la ricostruzione richiederebbe trasporto dei pattern fra primitive o stato aggiuntivo, senza beneficio ancora misurato. Possibile asimmetria demo del percorso sincrono preesistente, lasciata fuori scope. Test processore e frontend aggiornati, soltanto revisionati staticamente; gli esiti precedenti non validano queste nuove modifiche. Nessuna ulteriore attività di validazione dello step 7 o rimozione dello step 8 avviata.

**Consegna step 5:** autorizzati step 5–6 con commit distinti. Implementati tre comandi/handler CQRS con interfacce e unico DTO scalare, tre POST JSON e registrazioni DI. Controller: contesto/dipendente ottenuti dal server, form iniziale valido, CSRF dedicato per ogni azione, proprietà e progressivi delegati al processore. `AdminSecurity` con JSON; demo mode verificato esplicitamente come nelle azioni JSON del core, perché `DemoRestricted` effettua redirect HTML. Stato `failed` rilevato indipendentemente dal codice; messaggi funzionali traducibili al browser e dettagli nei log. Backend e percorso sincrono invariati. Test controller aggiornati, poi validati dall'utente dopo la rifinitura; esiti nel piano. Step 6 completato; step 7–8 non avviati.

**Consegna step 6:** modale Bootstrap comune, conferma esistente, client sequenziale `ThumbnailRegenerator` e `ImportBatchSizeCalculator` invariato. Eventi del client separano trasporto/elaborazione dalla presentazione nella pagina, riutilizzando `EventEmitter` già disponibile. Misura browser, unità effettive, limiti 1–100 e reset per dominio/fase; nessun calcolo con durata zero o zero unità. Arresto dopo il batch corrente, nessun `abort()` o retry automatico. Se la risposta va persa, non dichiarare l'arresto confermato: la prenotazione può durare altri 15 minuti. Form disabilitato durante il run e ripristinato al termine; reset alla selezione iniziale solo dopo successo. Percorso sincrono conservato come action/fallback senza JavaScript. Tutti i testi passano dalle traduzioni PHP/Twig native; rendering dei messaggi come testo. Quattro test Mocha creati e poi superati dall'utente; build e verifica BO ancora pendenti. Step 7–8 non avviati.

**Rifinitura approvata degli step 5–6:** messaggi AJAX specifici per preparazione, eliminazione, generazione, filigrana e placeholder, usando la fase server soltanto come fallback dei codici già mappati. Fase assente/sconosciuta: messaggio generico. Dettagli tecnici nei log; nessun parsing delle stringhe tradotte o nuova classificazione degli errori. Rimossa soltanto la classe inerte `btn-confirm-form`; corretto il test CSRF affinché chiami il batch. Confermati senza modifiche flusso `ConfirmModal`, ID shop rappresentativo e contratto server di run/progressivi. Nessun cambiamento sincrono o avvio dello step 7.

Questi file sono temporanei, devono rimanere aggiornati e non devono entrare nella PR definitiva. Non modificare `.gitignore` o `.git/info/exclude` per nasconderli. Rimuovere `_contesto/` solo come ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.

Il consolidamento degli step 2–4 è concluso (`3bf89c19efd`), con esiti automatici registrati dall'output dell'utente. L'autorizzazione storica degli step 5–6 con commit separati è stata eseguita; non autorizza nuovi commit automatici. Ora staging e commit sono esclusivamente dell'utente. Nessun push, squash, rebase o amend; nessuna modifica alle dipendenze/lockfile o esecuzione autonoma di test, build o verifica funzionale.

Stato della consegna: primitive, guardia sincrona e storage collegati da `ThumbnailRegenerationProcessor`; selezione, fingerprint, cursori e fasi implementati. Contesto server esplicito, nessun filtro shop alle immagini. Risultati esposti tramite CQRS/HTTP con errori localizzati e dettagli nei log; modale e client collegati. Test automatici mirati precedenti superati dall'utente; processore e frontend ora aggiornati da rieseguire; da completare build/cache e verifiche funzionali/manuali, prestazionali e finali. I riferimenti a test non eseguiti nelle consegne descrivono lo stato di allora, aggiornato dagli esiti successivi nel piano. Decisioni progettuali invariate; nessun avvio dello step 7.
