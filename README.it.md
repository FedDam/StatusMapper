# StatusMapper

Plugin per MantisBT che mostra ad alcuni utenti uno stato **esterno** al posto di uno **interno**.

Uso tipico: i clienti che segnalano i ticket vedono "In lavorazione" mentre il team porta il ticket attraverso "Test
interno", "Revisione interna" e così via. Gli sviluppatori continuano a vedere gli stati veri.

Per creare gli stati e sceglierne i colori c'è il plugin [CustomStatuses](https://github.com/FedDam/CustomStatuses).
I due plugin sono indipendenti.

## Requisiti

MantisBT 2.0.0 o successivo. Provato su 2.0.0, 2.28.3 e 2.29.0 (PHP da 7.0 a 8.3; il codice è compatibile con PHP 5.6).

## Installazione

1. Copiare la cartella `StatusMapper` in `plugins/` di Mantis.
2. Installarla da *Gestione → Plugin*.
3. Aprire la pagina di configurazione (serve `manage_plugin_threshold`, di default amministratore).

## Guida passo passo

Con le schermate di MantisBT 2.29.

### 1. Installa il plugin

1. Copia la cartella `StatusMapper` nella cartella `plugins/` di MantisBT (oppure scompatta lì la release che hai scaricato).
2. Entra come amministratore e apri **Gestisci → Gestisci plugin**. Sotto *Plugin disponibili* premi **Installa** nella riga di **StatusMapper**.

![Plugin disponibili](docs/images/it/manage_plugins_available.png)

3. Il plugin compare ora tra i *Plugin installati*. Clicca sul suo nome per aprire le impostazioni.

![Plugin installati](docs/images/it/manage_plugins_installed.png)

### 2. Crea gli stati interni (facoltativo)

StatusMapper *rinomina* gli stati solo per alcuni utenti. Gli stati interni (per esempio "In revisione") si possono creare con il plugin gemello [CustomStatuses](https://github.com/FedDam/CustomStatuses), oppure sono quelli che MantisBT ha già.

### 3. Apri le impostazioni

Senza mappature, tutti vedono gli stati veri.

![Impostazioni senza mappature](docs/images/it/sm_empty.png)

### 4. Aggiungi una mappatura

Premi **Nuova mappatura** e rispondi alle tre domande:

1. **Quale stato vuoi cambiare, e in cosa?** A sinistra lo stato interno, a destra quello che le persone devono vedere. L'esempio sotto i menu mostra il risultato.
2. **Per chi vale?** Gli utenti fino a questo livello (per esempio *segnalatore*, i clienti) vedono lo stato nuovo. Chi ha un livello più alto vede sempre quello vero.
3. **In quali progetti?** *Tutti i progetti*, oppure uno solo. La mappatura di un progetto vince su quella di tutti i progetti.

![Nuova mappatura](docs/images/it/sm_new_mapping.png)

### 5. Controlla l'elenco

Ogni mappatura si legge come una frase. **Modifica** la cambia, **Elimina** la toglie.

![Elenco delle mappature](docs/images/it/sm_list.png)

### 6. Prova l'anteprima

**Anteprima** mostra, per un livello e un progetto, come viene visto ogni stato vero. Usala prima di avvisare qualcuno.

![Anteprima](docs/images/it/sm_preview.png)

## Configurazione

Ogni mappatura si legge come una frase: *nel progetto X, gli utenti fino al livello Y vedono lo stato B al posto
dello stato A*.

- Una mappatura di un progetto vale solo in quel progetto; una "Tutti i progetti" vale ovunque. Per lo stesso stato
  interno vince quella del progetto.
- Chi ha un livello più alto vede lo stato vero.
- L'**anteprima** mostra, per un livello e un progetto, come viene mostrato ogni stato.

## Cosa copre

| Dove | Comportamento |
|---|---|
| Pagine web | Nomi e colori degli stati interni (classi CSS di Mantis 2.x e vecchio `bgcolor`) vengono sostituiti; gli stati interni spariscono dalle tendine e dalle righe dello storico. I campi dei moduli (`<textarea>`, `<input>`) non vengono mai toccati. |
| Esportazione CSV / Excel | Nomi degli stati sostituiti. |
| API REST (dalla 2.1) | Gli oggetti stato nelle risposte JSON (ticket, elenchi, storico) vengono sostituiti per chi fa la richiesta. |
| Mail di cambio stato | Non parte se lo stato che l'utente vede non cambia (es. due stati interni mappati sullo stesso esterno). |
| Testo delle mail | I nomi degli stati interni vengono sostituiti per ogni destinatario. |
| `GET /api/rest/plugins/StatusMapper/statuses` | Stati come li mostra la pagina web (nome, colore, flusso, mappatura). Risponde 403 a chi è soggetto a una mappatura. |

Non copre: `GET /api/rest/config?option=status_enum_string` (elenco grezzo degli stati), i feed RSS, e
Riepilogo/filtri, dove due stati interni mappati sullo stesso esterno compaiono come due righe uguali.

## Licenza

Vedi [LICENSE](LICENSE).
