// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Promemoria per preparare la PR

- [ ] Includere nella PR del core il modulo di prova installabile in `tests/Resources/modules/customermergetest/` e il relativo test d'integrazione. Nella descrizione, linkare la cartella e indicare come copiare il modulo in `modules/` per la prova manuale. Se si prepara un archivio ZIP installabile per i revisori, includere al suo interno la cartella `customermergetest/`.
- [ ] Inserire nella sezione **How to test** della PR i passaggi seguenti, in inglese. Verificare che i nomi del modulo, della tabella e dei comandi del Back Office corrispondano alla versione effettivamente inclusa.
- [ ] Coordinare la PR separata di `autoupgrade` per registrare `actionMergeCustomers` nelle installazioni esistenti, come previsto al punto 6.12 della roadmap.

## Prova manuale da riportare in «How to test»

1. Usare un'installazione di sviluppo con lo schema del branch. Copiare `tests/Resources/modules/customermergetest/` in `modules/` e installare il modulo dal Back Office.
2. Selezionare un singolo negozio senza condivisione clienti. Preparare due clienti di prova nello stesso negozio e annotare i loro ID e la direzione dell'accorpamento.
3. Aprire la scheda del cliente sorgente. Nel riquadro del modulo, aggiungere una riga di prova con il valore «Riga sorgente». Sulla scheda della destinazione, aggiungere «Riga destinazione». Annotare gli ID delle due righe.
4. Dalla scheda sorgente, avviare l'accorpamento, selezionare la destinazione e aprire l'anteprima. Verificare che compaiano la tabella del modulo tra quelle aggiuntive e il modulo tra quelli agganciati a `actionMergeCustomers`. Prima di confermare, controllare che le righe siano ancora assegnate ai rispettivi clienti.
5. Selezionare le conferme e completare l'accorpamento. Nella scheda del cliente mantenuto, verificare che il riquadro del modulo mostri entrambe le righe, con gli stessi ID e valori. Il test d'integrazione deve verificare anche che la tabella del modulo non contenga più riferimenti al cliente sorgente.
6. Usare una nuova coppia di prova per la verifica con modulo disabilitato o hook sganciato. L'anteprima deve continuare a rilevare la tabella e le righe del modulo devono rimanere invariate dopo l'accorpamento. Verificarlo nel database se il riquadro del modulo non è disponibile.
