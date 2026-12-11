// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### ROADMAP - ALLA FINE ELIMINARE TUTTA LA CARTELLA

# Roadmap

## Reset del progresso e avviso di abbandono — consegna corrente

Implementati i due interventi approvati: reset completo della modale prima dell'apertura, riusando `showPhase()`, e handler nativo `beforeunload` locale alla pagina, registrato su `started` e rimosso all'inizio di `settled`. Avviso attivo anche durante cancel del run precedente, senza aprire/aggiornare il progresso. Emissione di `started` spostata nel `try` di `start()` per garantire il ripristino dopo errori del listener. Un caso aggiunto al test frontend esistente; sola revisione statica, nessuna esecuzione. Dettagli e verifiche pendenti nel piano; limiti del browser nel documento funzionale. Modifiche senza staging o commit, nessuna ulteriore attività della roadmap avviata.

## Modalità operativa permanente

Staging e commit sono riservati esclusivamente all'utente. Codex lascia le modifiche nel working tree senza staging, non crea commit e non effettua push, squash, rebase o amend. A ogni consegna propone un titolo di commit in italiano e si ferma per revisione. Test, build e verifiche funzionali solo su esplicita autorizzazione dell'utente. Questa disposizione sostituisce tutte le precedenti istruzioni sulla creazione automatica dei commit; le consegne sottostanti restano uno storico.

## Correzione dell'interfaccia di annullamento precedente

Nella prova BO successiva a `a8325c2cc108`, l'utente ha riscontrato la riapertura indesiderata del progresso dopo Stop nella conferma. Corretto il rendering mediante il parametro `cancelling` esistente: form disabilitato durante cancel, nessuna apertura/aggiornamento della modale, notifiche native di esito, ripristino del form dopo successo/errore, nessun riavvio. Eventi iniziali di cancel spostati nel `try`; backend e arresto ordinario invariati. Test frontend adeguati e sola revisione statica; verifiche dell'utente pendenti nel piano. Modifiche lasciate senza staging né commit, senza avanzare nella roadmap.

## Annullamento di una precedente esecuzione — 11 dicembre 2026

Durante la prova BO l'utente ha riscontrato che, dopo un refresh, un nuovo avvio restituisce `Another thumbnail regeneration is already running.` e non offre più l'annullamento della prenotazione precedente. Soluzione approvata implementata: conflitto di avvio con `cancellableRunId` opzionale, identificato sotto lock soltanto per il proprietario; `ConfirmModal` e cancel/CQRS esistenti riutilizzati, nessun riavvio automatico. Lock fisico occupato: conflitto generico, limite accettato.

Test storage, controller e frontend aggiornati e revisionati staticamente; nessun test, build o verifica funzionale eseguiti da Codex. Comandi e prove ancora da effettuare nella sezione dedicata di `03_IMPLEMENTATION_PLAN.md`. Questa consegna non avvia ulteriori attività degli step 7–8; attendere gli esiti dell'utente.

## Obiettivo

Preparare una PR per `develop` che suddivida la rigenerazione delle miniature BO in batch AJAX sequenziali, con avanzamento e interruzione, preservando eliminazione preventiva, CQRS sincrono e CLI.

## Ripresa in una nuova chat

Prima di sviluppare, leggere **tutti** i documenti nell'ordine numerico:

1. Questo documento: stato e prossimo passo.
2. [01_CONTEXT.md](01_CONTEXT.md): requisiti, decisioni e scope.
3. [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md): evidenze del codice, alternative e limiti.
4. [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md): attività, file e verifiche.

Leggere anche le istruzioni applicabili del repository. Verificare branch, commit e working tree prima di usare le analisi come riferimento.

## Stato e checklist

Stato attuale: step 2–6 implementati; revisione statica globale positiva e correzioni circoscritte approvate applicate. Esiti precedenti dell'utente dopo `eb7c31cdd69`: 37 test PHP, 164 asserzioni e 4 test frontend, con rotte/servizi verificati. Dopo le correzioni correnti, test processore e frontend aggiornati da rieseguire; nessun nuovo esito dichiarato. Dettagli e storico nel piano. Validazione funzionale e prestazionale non completata.

Verifica iniziale del consolidamento: branch `improvement/batch-thumbnail-regeneration`, HEAD `2cb42e4b1b5`, working tree pulito. Base sorgente `develop` e analisi storica indicate negli altri documenti.

Gli step corrispondono alla sequenza di `03_IMPLEMENTATION_PLAN.md`:

Ogni step implementativo (2–6) comprende solo i test realmente necessari, preferibilmente aggiornando quelli esistenti, e la revisione statica di codice e test. Codex fornisce comandi esatti e indicazioni manuali, senza eseguire autonomamente test o verifiche funzionali: l'esecuzione spetta all'utente. Distinguere test creati/aggiornati, da eseguire ed eseguiti con esito verificato. Nessuna copertura fine a sé stessa, suite elaborata o duplicazione.

- [x] **Step 1 — Confermare la base e chiudere il progetto minimo:** analisi, documentazione, principi, dipendenze e approvazione delle soluzioni completati.
- [x] **Step 2 — Estrarre le primitive e correggere i difetti direttamente coinvolti:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 3 — Implementare stato temporaneo e mutua esclusione:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 4 — Implementare selezione, cursori e fasi:** implementazione e revisione statica completate; test processore aggiornato dopo la revisione globale da rieseguire; verifiche manuali pendenti.
- [x] **Step 5 — Esporre il protocollo HTTP:** implementazione, revisione statica, test controller e registrazione rotte/servizi verificati; prove funzionali pendenti.
- [x] **Step 6 — Implementare modale e client sequenziale:** implementazione e revisione statica completate; test frontend aggiornati da rieseguire; build e verifiche BO pendenti.
- [ ] **Step 7 — Verificare e chiudere:** completare i test necessari, revisione complessiva, istruzioni per verifiche di integrazione/regressione e funzionali/manuali a carico dell'utente, sintesi degli esiti disponibili.
- [ ] **Step 8 — Rimuovere `_contesto/`: ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.**

Consegna corrente: fase corrente mostrata all'avvio effettivo del batch e lingua predefinita riutilizzata nel batch placeholder; test esistenti adeguati. Regex lasciate invariate per evitare complessità senza beneficio misurato. Demo sincrono fuori scope. Nessuna esecuzione di Codex, nessun push. Nessuna ulteriore attività dello step 7 avviata.

Strategia: test minimi, revisione statica di Codex ed esecuzione manuale dell'utente. Comandi e procedura BO nelle consegne degli step 5–6 in `03_IMPLEMENTATION_PLAN.md`.

## Criticità aperte

- Non restano approvazioni progettuali pendenti sulle soluzioni documentate; conservare i limiti e i rischi descritti nell'analisi.
- Restano da misurare durante lo sviluppo costi delle liste e durata delle singole operazioni; nessuna garanzia prestazionale è stata verificata.

Dettagli e limiti sono negli altri documenti: non duplicarli qui.

## Prossimo passo

**Revisione dell'utente del reset del progresso e dell'avviso di abbandono**, esecuzione del test frontend aggiornato, build e prova BO secondo la nuova consegna nel piano. Staging e commit esclusivamente dell'utente. Le verifiche pregresse ancora pendenti restano documentate, senza avviare altre attività dello step 7; step 8 non avviato.

## Manutenzione

Aggiornare questa checklist al completamento di ogni attività, indicando ciò che è in corso e separando implementazione pronta da validazione ancora da eseguire. Aggiornare gli altri documenti quando cambiano evidenze, decisioni, criticità o piano. Non dichiarare superati test o completate verifiche non eseguite. Non escludere `_contesto/` tramite Git.
