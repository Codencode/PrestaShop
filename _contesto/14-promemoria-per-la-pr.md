// TODO <cnc> ===== ACCORPAMENTO UTENTI ===== DA ELIMINARE ALLA FINE =====

# Promemoria per preparare la PR

- [ ] Includere nella PR del core il modulo di prova installabile in `tests/Resources/modules/customermergetest/` e il relativo test d'integrazione. Nella descrizione, linkare la cartella e indicare come copiare il modulo in `modules/` per la prova manuale. Se si prepara un archivio ZIP installabile per i revisori, includere al suo interno la cartella `customermergetest/`.
- [ ] Inserire nella sezione **How to test** della PR i passaggi seguenti, in inglese. Verificare che i nomi del modulo, della tabella e dei comandi del Back Office corrispondano alla versione effettivamente inclusa.
- [ ] Coordinare la PR separata di `autoupgrade` per registrare `actionMergeCustomers` nelle installazioni esistenti, come previsto al punto 6.12 della roadmap.

## Prova manuale da riportare in «How to test»

1. Usare un'installazione di sviluppo con lo schema del branch e con l'hook `actionMergeCustomers` registrato. Copiare `tests/Resources/modules/customermergetest/` in `modules/` e installare **Customer merge test** dal Back Office.
2. Selezionare un singolo negozio senza condivisione clienti. Preparare due clienti di prova nello stesso negozio e annotare i loro ID e la direzione dell'accorpamento.
3. Aprire la scheda del cliente sorgente. Nel riquadro **Customer merge test records**, inserire «Riga sorgente» nel campo **Test value** e premere **Add test record**. Sulla scheda della destinazione, aggiungere «Riga destinazione» allo stesso modo. Annotare i due **Record ID**.
4. Dalla scheda sorgente, avviare l'accorpamento, selezionare la destinazione e aprire l'anteprima. Verificare che tra le tabelle aggiuntive compaia `PREFIX_customermergetest_record` (con il prefisso dell'installazione) con una riga della sorgente e che tra i moduli agganciati a `actionMergeCustomers` compaia `customermergetest` abilitato. Prima di confermare, controllare che le righe siano ancora assegnate ai rispettivi clienti.
5. Selezionare le conferme e completare l'accorpamento. Nella scheda del cliente mantenuto, verificare che il riquadro del modulo mostri entrambe le righe, con gli stessi ID e valori. Il test d'integrazione deve verificare anche che la tabella del modulo non contenga più riferimenti al cliente sorgente.
6. Usare una nuova coppia di prova per la verifica con il modulo disabilitato. Aggiungere le righe prima di disabilitarlo. L'anteprima deve rilevare ancora la tabella e mostrare il modulo come inattivo o disabilitato nel negozio. Dopo l'accorpamento, controllare nel database che entrambe le righe siano invariate, compreso l'ID del cliente sorgente rimasto nella tabella del modulo.
7. Disinstallare il modulo alla fine della prova per rimuovere la sua tabella di test.

## Prova automatica da citare nella PR

Eseguire sul database MySQL/MariaDB di test la suite HTTP del Back Office. Il filtro seguente seleziona i due casi del modulo, abilitato e disabilitato.

```powershell
php -d date.timezone=UTC ./vendor/bin/phpunit -c tests/Integration/phpunit-isolated.xml --filter testTheInstalledModuleHandlesItsOwnRecordsDuringTheMerge tests/Integration/PrestaShopBundle/Controller/Sell/Customer/CustomerMergeControllerTest.php
```
