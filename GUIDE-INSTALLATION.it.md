# LinkBay: Guida all'installazione e all'uso

Grazie per aver scelto **LinkBay**, il connettore eBay per PrestaShop.
Questa guida ti accompagna dall'installazione alla sincronizzazione di scorte e prezzi.

---

## 1. Presentazione

LinkBay **importa i tuoi annunci eBay** in PrestaShop e **sincronizza le scorte** in entrambe le direzioni, in modo continuo grazie al cron integrato. Gestisce anche i tuoi **ordini eBay** (cliente, indirizzo, prodotti), le **varianti**, le **tasse**, i **marketplace**, una **scorta di sicurezza** e i **prezzi dinamici**.

> **Nessun account sviluppatore eBay richiesto.** L'applicazione eBay e il servizio di attivazione sono forniti da Beassisted: basta cliccare su **«Connetti a eBay»** e autorizzare il tuo account venditore.

---

## 2. Requisiti

| Elemento | Requisito |
|---|---|
| PrestaShop | 1.7.8 o superiore |
| PHP | 7.4 o superiore |
| eBay | Un account **venditore** attivo |

---

## 3. Installazione

1. Nel back office: **Moduli → Gestione moduli**.
2. Clicca su **«Aggiungi un modulo»** e carica `linkbay.zip`.
3. Clicca su **«Installa»**. Il modulo crea le proprie tabelle e il menu **LinkBay** (nessuna tabella di PrestaShop viene modificata).

---

## 4. Connessione a eBay

1. Vai su **LinkBay → Configurazione**.
2. Clicca **«Connetti a eBay»**.
3. Accedi al tuo account **venditore** eBay e **autorizza** l'applicazione.
4. Il negozio recupera automaticamente i token di accesso: non c'è nessun codice da inserire.

> ⚠️ **Modalità manutenzione**: disattivala durante la connessione (**Parametri del negozio → Generale → Manutenzione → «Attiva negozio»**). eBay rimanda il browser a un URL del negozio, bloccato dalla pagina di manutenzione.

> 💬 Serve aiuto? **contact@beassistnow.com**

---

## 5. Impostazioni consigliate

In **LinkBay → Configurazione**:

- **Nome utente eBay**: il tuo identificativo venditore (es. `bridgefurb`). Viene rilevato automaticamente dal tuo primo ordine eBay.
- **Mercati eBay**: spunta il sito o i siti eBay dove vendi (Francia, Germania, Regno Unito…).
- **Regola fiscale per i prodotti importati**: scegli la regola PrestaShop applicata **ai prodotti importati**. eBay include l'IVA; il modulo converte al prezzo senza imposte.
  - ⚠️ Se usi un **modulo IVA di terze parti**, seleziona **«Nessuna regola fiscale»** per evitare conflitti.
- **Categoria PrestaShop predefinita**: la categoria di destinazione.
- **Scorta di sicurezza**: mantieni un margine di sicurezza (es. invia l'80 % delle scorte reali).
- **Regole di prezzo competitive (prezzi dinamici)**: crea le tue regole (es. «se scorte > 50, riduci del 5 %; se scorte < 5, aumenta del 10 %»).
- **Modalità demo**: disattivata per impostazione predefinita. Attivala per provare il modulo con un catalogo simulato, senza account eBay.

---

## 6. Utilizzo

### Importazione automatica
Il **cron integrato** importa gli annunci attivi e sincronizza le scorte. La frequenza è configurabile (predefinita: 15 min) e non serve un cron sul server. La prima importazione può richiedere diversi minuti a seconda del numero di prodotti (oltre 2 ore per alcuni negozi con più di 500 prodotti).

### Importazione manuale
**LinkBay → Importa**: sfoglia le categorie eBay tramite il **menu a discesa**, spunta gli annunci, poi **«Importa selezionati»**.

### Ordini eBay
Il modulo ricrea i tuoi ordini eBay in PrestaShop (cliente, indirizzo, prodotti), li segna come pagati e aggiorna le scorte automaticamente.

### Pannello
**LinkBay → Pannello**: una checklist dei problemi da correggere, con **«Ripara automaticamente»** (es. combinazioni obsolete, errori di importazione, immagini mancanti). Basta un clic.

---

## 7. Compatibilità con gli altri moduli

- LinkBay gestisce **solo i prodotti mappati verso eBay**. Non modifica mai i prodotti che gestisci altrove.
- Non cambia mai le **impostazioni fiscali globali** del negozio.
- La scheda **«Compatibilità e conflitti»** elenca i moduli attivi che reagiscono anche alle modifiche dei prodotti.
- **IVA**: se un modulo di terze parti gestisce l'IVA, scegli **«Nessuna regola fiscale»** in LinkBay: quel modulo continua a funzionare, senza conflitti.

---

## 8. Risoluzione dei problemi

| Problema | Soluzione |
|---|---|
| «invalid_grant» al ritorno da eBay | La connessione è già riuscita (doppia chiamata del callback). Ricarica il back office. |
| Annunci non trovati | Controlla il tuo **nome utente eBay** e i **marketplace** selezionati. |
| Prezzi invariati | Assicurati che una regola prezzi corrisponda alle scorte attuali. |
| Connessione persa | Clicca di nuovo **«Connetti a eBay»** nella configurazione. |

---

## 9. Supporto

📧 **contact@beassistnow.com**: Beassisted è a tua disposizione per la configurazione e ogni domanda.

---

*LinkBay · © Beassisted*
