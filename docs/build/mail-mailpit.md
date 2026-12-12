# Envoyer des e-mails avec Mailpit

## Introduction

Une application envoie des e-mails : confirmation d'inscription, mot de passe oublié, accusé de réception d'un formulaire de contact... Pendant le développement, chaque test enverrait un **vrai** message, peut-être à une vraie personne.

[Mailpit](https://mailpit.axllent.org){:target="_blank"} est un **faux serveur de mails** fourni avec les services Docker du framework : il reçoit les mails de l'application, ne les envoie **jamais** à leur destinataire et les affiche dans une **boîte de réception web**.

Dans cette page, nous allons :

| Étape | Ce que l'on construit | Ce que l'on apprend |
|-------|-----------------------|---------------------|
| - | Rien : on comprend | Le protocole SMTP, le trajet d'un mail et la place de Mailpit |
| 1 | Le service `MailService` | Se connecter à un serveur SMTP avec la variable `MAILER_DSN` |
| 2 | Un mail au **format texte** | Le mail le plus simple : un contenu sans mise en forme |
| 3 | Un mail au **format HTML** | Mettre en forme un mail, et lui donner une version texte |
| 4 | Un mail HTML avec la **couche vue (Twig)** | Écrire le contenu du mail dans un template, comme une page |
| 5 | Le formulaire `/contact` | Envoyer le mail depuis un controller, gérer l'échec de l'envoi |
| 6 | Rien : on observe | Lire les mails, leurs en-têtes et leur compatibilité dans Mailpit |
| 7 | Une pièce jointe | Joindre un fichier à un mail |

## Comment un mail est envoyé : le protocole SMTP

### Le trajet d'un mail

Un mail ne va pas directement de l'application à la boîte du destinataire. Il passe de serveur en serveur, comme une lettre passe par plusieurs bureaux de poste :

```mermaid
flowchart LR
    A["Application PHP<br>(client SMTP)"] -->|"SMTP<br>port 587"| E["Serveur SMTP d'envoi<br>(hébergeur, établissement)"]
    E -->|"DNS : qui reçoit<br>les mails de exemple.fr ?"| DNS[("Enregistrement MX")]
    E -->|"SMTP<br>port 25"| R["Serveur de réception<br>de exemple.fr"]
    R --> B[("Boîte aux lettres<br>de camille.martin")]
    B -->|"IMAP / POP3"| M(["Messagerie de Camille<br>(Thunderbird, webmail...)"])
```

| Acteur | Rôle | Protocole |
|--------|------|-----------|
| **Application** (client SMTP) | Écrit le mail et le remet au serveur d'envoi | SMTP |
| **Serveur SMTP d'envoi** | Vérifie que l'application a le droit d'envoyer (identifiant et mot de passe), puis cherche le serveur du destinataire | SMTP |
| **Enregistrement MX** | Entrée du DNS qui indique quel serveur reçoit les mails d'un domaine (`exemple.fr`) | DNS |
| **Serveur de réception** | Accepte le mail et le dépose dans la boîte du destinataire | SMTP |
| **Messagerie du destinataire** | Lit les mails de la boîte aux lettres | IMAP ou POP3 |

**SMTP** (*Simple Mail Transfer Protocol*) sert uniquement à **envoyer** et transporter les mails. Pour les **lire**, la messagerie du destinataire utilise un autre protocole : IMAP ou POP3. Notre application ne fait qu'envoyer : elle ne parle que SMTP.

### Le dialogue SMTP

SMTP est un protocole **texte** : le client envoie des commandes, le serveur répond par un code à trois chiffres (`2xx` : succès, `3xx` : en attente de la suite, `4xx` et `5xx` : erreur).

```mermaid
sequenceDiagram
    autonumber
    participant C as Application (client SMTP)
    participant S as Serveur SMTP (Mailpit)

    C->>S: Connexion TCP (port 1025)
    S-->>C: 220 Service ready
    C->>S: EHLO mon-application
    S-->>C: 250 (liste de ce que le serveur sait faire)
    C->>S: MAIL FROM no-reply@edu-framework.local
    S-->>C: 250 Ok
    C->>S: RCPT TO camille.martin@exemple.fr
    S-->>C: 250 Ok
    C->>S: DATA
    S-->>C: 354 Envoyez le mail, terminez par une ligne avec un point
    C->>S: En-têtes, ligne vide, contenu, puis "."
    S-->>C: 250 Ok : mail accepté
    C->>S: QUIT
    S-->>C: 221 Fermeture de la connexion
```

Voici le même dialogue, tel qu'il a réellement eu lieu avec Mailpit (`C:` le client, `S:` le serveur) :

```text
S: 220 70804ae11ed5 Mailpit ESMTP Service ready
C: EHLO mon-application
S: 250-70804ae11ed5 greets mon-application
S: 250-SIZE 52428800
S: 250-AUTH LOGIN PLAIN
S: 250-ENHANCEDSTATUSCODES
S: 250-8BITMIME
S: 250 SMTPUTF8
C: MAIL FROM:<no-reply@edu-framework.local>
S: 250 2.1.0 Ok
C: RCPT TO:<camille.martin@exemple.fr>
S: 250 2.1.5 Ok
C: DATA
S: 354 Start mail input; end with <CR><LF>.<CR><LF>
C: From: no-reply@edu-framework.local
C: To: camille.martin@exemple.fr
C: Subject: Bonjour
C:
C: Ce mail a ete envoye a la main.
C: .
S: 250 2.0.0 Ok: queued as 7BbgWTzKKLgihKnEuit2AG
C: QUIT
S: 221 2.0.0 70804ae11ed5 Mailpit ESMTP Service closing transmission channel
```

| Commande | Rôle |
|----------|------|
| `EHLO` | Le client se présente ; le serveur répond avec ce qu'il sait faire (taille maximale, authentification...) |
| `MAIL FROM` | L'adresse de l'expéditeur |
| `RCPT TO` | L'adresse du destinataire (une commande par destinataire) |
| `DATA` | Le contenu du mail : les en-têtes (`From`, `To`, `Subject`...), une ligne vide, puis le texte. Une ligne avec un seul point termine le mail |
| `QUIT` | Ferme la connexion |

Vous n'écrirez jamais ces commandes à la main : la bibliothèque **Symfony Mailer** s'en charge. Mais quand un envoi échoue, le message d'erreur reprend souvent un de ces codes.

!!! tip "Rejouer le dialogue"

    Mailpit démarré, vous pouvez rejouer ce dialogue avec `telnet localhost 1025` (si telnet est installé sur votre poste) : le mail apparaît dans la boîte de réception de Mailpit.

### Les ports SMTP

| Port | Usage | Sécurité |
|------|-------|----------|
| `25` | Transport entre serveurs (serveur d'envoi => serveur de réception) | Souvent bloqué pour les particuliers et les hébergeurs, contre le spam |
| `587` | Envoi par une application ou une messagerie (*submission*) | Connexion chiffrée après la commande `STARTTLS`, identifiant et mot de passe |
| `465` | Envoi par une application ou une messagerie | Connexion chiffrée dès le départ (SMTPS) |
| `1025` | **Mailpit**, en développement | Ni chiffrement ni mot de passe : le serveur n'est joignable que depuis votre poste |

### La place de Mailpit

En développement, Mailpit **remplace toute la chaîne** : il joue le rôle du serveur SMTP d'envoi, garde le mail au lieu de chercher le serveur du destinataire, et sert de messagerie pour le lire.

```mermaid
flowchart TB
    subgraph prod ["En production"]
        direction LR
        A1["Application"] -->|"SMTP 587"| E1["Serveur SMTP<br>d'envoi"] -->|"SMTP 25"| R1["Serveur du<br>destinataire"] --> B1(["Messagerie du<br>destinataire"])
    end
    subgraph dev ["En développement"]
        direction LR
        A2["Application"] -->|"SMTP 1025"| M2[("Mailpit")]
        M2 -->|"http://localhost:8025"| D2(["Boîte de réception<br>web du développeur"])
    end
    prod ~~~ dev
```

| Rôle | En production | En développement |
|------|---------------|------------------|
| Serveur SMTP d'envoi | Celui de votre hébergeur, de votre établissement ou d'un service d'envoi | **Mailpit** (port `1025`) |
| Remise au destinataire | Le mail part vers le serveur du destinataire | **Aucune** : Mailpit garde le mail, quel que soit le destinataire |
| Lecture du mail | La messagerie du destinataire | **L'interface web de Mailpit** (port `8025`) |
| Configuration de l'application | `MAILER_DSN` vers le vrai serveur | `MAILER_DSN` vers Mailpit |

Le code de l'application est **le même** dans les deux cas : seule la variable `MAILER_DSN` change. Mailpit est un *capteur* de mails : vous pouvez écrire à n'importe quelle adresse, même inexistante, sans risque.

### MAILER_DSN : l'adresse du serveur SMTP

Un **DSN** (*Data Source Name*) décrit en une ligne comment joindre un service. Pour un serveur SMTP :

```text
smtp://utilisateur:mot-de-passe@smtp.exemple.fr:587
└──┘   └─────────────────────┘ └─────────────┘ └─┘
schéma      identifiants            hôte       port
```

Avec Mailpit, pas d'identifiants : `smtp://localhost:1025`.

## Prérequis

!!! info "Lecture obligatoire"

    - [Construire un formulaire](controller-edu-post.md) et [Protéger un formulaire (CSRF)](csrf.md)
    - [Déclarer une route avec #[Route]](route-attribute.md)
    - [Démarrer les services](../installation/start-services.md) : Mailpit est un service Docker

### Démarrer Mailpit

Le fichier `compose.yaml` déclare le service `mailer` (image `axllent/mailpit`). Démarrez-le seul :

```shell
docker compose up -d mailer
```

ou avec tous les services de l'application :

```shell
docker compose up -d
```

Ouvrez [http://localhost:8025](http://localhost:8025){:target="_blank"} : la boîte de réception est vide. L'adresse est aussi disponible au survol du bloc **DEV** de la [barre de debug](debug-bar.md).

### Installer la bibliothèque Symfony Mailer

Edu Framework fournit le serveur de test, pas l'envoi des mails : nous utilisons la bibliothèque [Symfony Mailer](https://symfony.com/doc/current/mailer.html){:target="_blank"}, qui fonctionne seule, sans le framework Symfony.

```shell
composer require symfony/mailer
```

!!! tip "Application lancée dans Docker"

    Symfony Mailer n'a besoin d'aucune extension PHP : la commande fonctionne sur votre poste comme dans le conteneur (`docker compose exec frankenphp composer require symfony/mailer`). Le dossier `vendor/` est partagé entre les deux.

### Les variables du mail

| Variable | Rôle | Valeur par défaut |
|----------|------|-------------------|
| `MAILER_DSN` | Adresse du serveur SMTP utilisé pour envoyer les mails | `smtp://localhost:1025` |
| `MAILER_SMTP_PORT` | Port SMTP de Mailpit publié sur votre poste | `1025` |
| `MAILER_UI_PORT` | Port de l'interface web de Mailpit | `8025` |

La valeur de `MAILER_DSN` dépend de l'endroit où tourne l'application :

=== "Serveur local (php bin/edu start)"

    L'application tourne sur votre poste : Mailpit est joignable par le port publié sur `localhost`. C'est la valeur du fichier `.env` :

    ```dotenv
    MAILER_DSN="smtp://localhost:1025"
    ```

=== "Application dans Docker"

    L'application tourne dans le conteneur `frankenphp` : `localhost` désigne le conteneur lui-même. Le fichier `compose.yaml` remplace donc la valeur du `.env` par le **nom du service** :

    ```yaml
    MAILER_DSN: smtp://mailer:1025
    ```

    Vous n'avez rien à modifier.

!!! warning "Garder MAILER_DSN et MAILER_SMTP_PORT alignés"

    Si vous changez `MAILER_SMTP_PORT` (par exemple `1026` parce que le port `1025` est déjà utilisé), modifiez aussi le port de `MAILER_DSN` : `smtp://localhost:1026`.

## Étape 1 : le service MailService

Plutôt que d'écrire le code d'envoi dans chaque controller, nous le regroupons dans un **service**. Créez le fichier `app/Service/MailService.php` :

```php
<?php

namespace Service;

use Studoo\EduFramework\Core\ConfigCore;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class MailService
{
    private Mailer $mailer;

    public function __construct()
    {
        // Le serveur SMTP est lu dans la variable MAILER_DSN du fichier .env
        $transport = Transport::fromDsn(ConfigCore::getEnv('MAILER_DSN'));
        $this->mailer = new Mailer($transport);
    }

    /**
     * Crée un mail avec l'expéditeur de l'application, le destinataire et l'objet
     *
     * @param string $to Adresse du destinataire
     * @param string $subject Objet du mail
     */
    private function createEmail(string $to, string $subject): Email
    {
        return (new Email())
            ->from(new Address('no-reply@edu-framework.local', 'Edu Framework'))
            ->to($to)
            ->subject($subject);
    }
}
```

Trois objets travaillent ensemble :

```mermaid
flowchart LR
    ENV[".env<br>MAILER_DSN"] -->|"Transport::fromDsn()"| T["Transport<br>(connexion SMTP)"]
    E["Email<br>expéditeur, destinataire,<br>objet, contenu"] -->|"send()"| M["Mailer<br>(le facteur)"]
    M --> T
    T -->|"SMTP"| MP[("Mailpit")]
```

| Objet | Rôle | Dans le dialogue SMTP |
|-------|------|-----------------------|
| `Transport` | La connexion au serveur SMTP, construite à partir de `MAILER_DSN` | La connexion, `EHLO`, `QUIT` |
| `Mailer` | Le facteur : il remet le mail au transport avec `send()` | `MAIL FROM`, `RCPT TO`, `DATA` |
| `Email` | Le mail lui-même : expéditeur, destinataire, objet, contenu, pièces jointes | Le contenu envoyé après `DATA` |

La méthode `createEmail()` prépare la partie commune à tous les mails. Il reste à lui donner un **contenu** : c'est l'objet des étapes 2, 3 et 4, une par format.

```mermaid
flowchart LR
    CE["createEmail()<br>expéditeur, destinataire, objet"]
    ST["Étape 2<br>sendText()"] -->|"->text()"| CE
    SH["Étape 3<br>sendHtml()"] -->|"->html() + ->text()"| CE
    TW[("Template Twig<br>email/*.html.twig")] -->|"render()"| SP["Étape 4<br>sendTemplate()"]
    SP -->|"HTML généré"| SH
    CE --> M["Mailer::send()"]
```

## Étape 2 : un mail au format texte

Le format **texte** est le plus simple : un contenu brut, sans gras, sans couleur, sans lien cliquable. Toutes les messageries savent l'afficher. Ajoutez la méthode `sendText()` au `MailService` :

```php
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

    /**
     * Envoie un mail au format texte
     *
     * @param string $to Adresse du destinataire
     * @param string $subject Objet du mail
     * @param string $text Contenu du mail, sans mise en forme
     * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
     */
    public function sendText(string $to, string $subject, string $text): void
    {
        $email = $this->createEmail($to, $subject)
            ->text($text);

        $this->mailer->send($email);
    }
```

### Tester l'envoi

Pour essayer le service, créez un controller de test `app/Controller/MailTestController.php` avec la route `/mail/test` :

```php
<?php

namespace Controller;

use Service\MailService;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduRoute\Attribute\Route;

class MailTestController
{
    #[Route('/mail/test', name: 'mail_test')]
    public function index(Request $request): string|null
    {
        $mailService = new MailService();

        // 1. Format texte
        $mailService->sendText(
            'camille.martin@exemple.fr',
            'Test au format texte',
            "Bonjour Camille,\n\nCe mail est au format texte : aucune mise en forme.\n\nL'équipe Edu Framework"
        );

        return 'Mail envoyé : ouvrez Mailpit (http://localhost:8025)';
    }
}
```

Ouvrez la page `/mail/test`, puis Mailpit. Le mail n'a qu'un onglet de contenu, **Text** : les retours à la ligne (`\n`) sont conservés, rien n'est mis en forme.

![Un mail au format texte dans Mailpit](../assets/9bd6f4d9fb6083d0b9d923522eb8805b_MD5-db6b1785.jpeg)

!!! warning "Une page de test, pas une page de production"

    La route `/mail/test` envoie un mail à chaque visite. Supprimez le controller une fois vos essais terminés.

## Étape 3 : un mail au format HTML

Le format **HTML** permet de mettre en forme le mail : titres, gras, couleurs, liens, images. Ajoutez la méthode `sendHtml()` :

```php
    /**
     * Envoie un mail au format HTML, accompagné de sa version texte
     *
     * @param string $to Adresse du destinataire
     * @param string $subject Objet du mail
     * @param string $html Contenu du mail en HTML
     * @param string|null $attachment Chemin d'un fichier à joindre (voir l'étape 7)
     * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
     */
    public function sendHtml(string $to, string $subject, string $html, ?string $attachment = null): void
    {
        $email = $this->createEmail($to, $subject)
            ->html($html)
            // Version texte : lue par les messageries qui n'affichent pas le HTML
            ->text(html_entity_decode(strip_tags($html), ENT_QUOTES));

        if ($attachment !== null) {
            $email->attachFromPath($attachment);
        }

        $this->mailer->send($email);
    }
```

Le mail contient **deux versions** du même contenu : le HTML, et une version texte obtenue en retirant les balises (`strip_tags()`) puis en décodant les caractères spéciaux (`&#039;` redevient `'`). Certaines messageries n'affichent pas le HTML, et les filtres anti-spam se méfient d'un mail qui n'a pas de version texte.

Ajoutez l'envoi au controller de test :

```diff
         // 1. Format texte
         $mailService->sendText(
             ...
         );

+        // 2. Format HTML
+        $mailService->sendHtml(
+            'camille.martin@exemple.fr',
+            'Test au format HTML',
+            '<h1>Bonjour Camille,</h1><p>Ce mail est au format <strong>HTML</strong> : il peut être mis en forme.</p><p>L\'équipe Edu Framework</p>'
+        );
```

Dans Mailpit, le mail a maintenant les onglets **HTML** (le mail mis en forme), **HTML Source** et **Text** (la version texte) :

![Un mail au format HTML dans Mailpit](../assets/1181c5aa4b74c99dc8c36c22e972d467_MD5-0475b7ab.jpeg)

Écrire le HTML dans une chaîne PHP devient vite illisible dès que le mail grandit, et mélange la présentation avec le code. C'est le rôle de la **couche vue**.

## Étape 4 : un mail HTML avec la couche vue (Twig)

Dans une architecture [MVC](concept-mvc.md), la présentation est écrite dans la **vue** : un template Twig. Un mail HTML est une présentation comme une autre, il a donc lui aussi son template.

```mermaid
flowchart TB
    subgraph page ["Une page"]
        direction LR
        C1["Controller"] -->|"render('contact/index.html.twig')"| V1[("Vue Twig")]
        V1 -->|"HTML"| N(["Navigateur"])
    end
    subgraph mail ["Un mail"]
        direction LR
        C2["MailService"] -->|"render('email/contact.html.twig')"| V2[("Vue Twig")]
        V2 -->|"HTML"| SMTP(["Serveur SMTP"])
    end
    page ~~~ mail
```

La même méthode `TwigCore::getEnvironment()->render()` génère la page et le mail : seule la destination du HTML change.

### Le template du mail

Rangez les templates de mails dans un dossier `email`, pour ne pas les confondre avec les pages. Créez `app/Template/email/contact.html.twig` :

```twig
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: Arial, sans-serif; color: #333;">
    <h1 style="color: #f59e0b;">Bonjour {{ nom }},</h1>
    <p>Merci pour votre message, nous vous répondrons rapidement.</p>
    <p>Pour rappel, voici ce que vous nous avez écrit :</p>
    <blockquote style="border-left: 4px solid #f59e0b; padding-left: 12px; color: #555;">
        {{ message|nl2br }}
    </blockquote>
    <p>L'équipe Edu Framework</p>
</body>
</html>
```

Le filtre `nl2br` transforme les retours à la ligne du message en balises `<br>`. Twig **échappe** les variables (`<script>` devient `&lt;script&gt;`) : un visiteur ne peut pas injecter de HTML dans le mail.

!!! tip "Le CSS d'un mail s'écrit dans l'attribut style"

    Beaucoup de messageries (Gmail, Outlook...) ignorent les balises `<style>` et les fichiers CSS externes. Écrivez le CSS **directement sur les balises** avec l'attribut `style`. L'onglet *HTML Check* de Mailpit (voir l'étape 6) indique ce qui ne sera pas affiché.

### La méthode sendTemplate()

La méthode génère le HTML avec Twig, exactement comme un controller génère une page, puis le confie à `sendHtml()` :

```php
use Studoo\EduFramework\Core\View\TwigCore;
use Twig\Error\Error;

    /**
     * Envoie un mail au format HTML dont le contenu est généré par un template Twig (couche vue)
     *
     * @param string $to Adresse du destinataire
     * @param string $subject Objet du mail
     * @param string $template Template Twig du corps du mail (Exemple : email/contact.html.twig)
     * @param array<string, mixed> $context Variables transmises au template
     * @param string|null $attachment Chemin d'un fichier à joindre (voir l'étape 7)
     * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
     * @throws Error Le template Twig est introuvable ou contient une erreur
     */
    public function sendTemplate(string $to, string $subject, string $template, array $context = [], ?string $attachment = null): void
    {
        $html = TwigCore::getEnvironment()->render($template, $context);

        $this->sendHtml($to, $subject, $html, $attachment);
    }
```

!!! info "Et la barre de debug ?"

    `TwigCore::getEnvironment()->render()` renvoie le résultat de Twig, sans la barre de debug : elle est ajoutée par le framework à la **page** envoyée au navigateur, pas aux rendus. Le mail ne la contient donc pas, même en développement.

!!! warning "Projet en version v2.20.0 ou antérieure"

    Jusqu'à la v2.20.0, `render()` ajoutait la barre de debug à tout ce qu'il générait en développement (`APP_ENV=dev`) : elle se retrouvait dans le mail (son CSS, son JavaScript, ses liens vers le profiler), qui passait de 2 Ko à plus de 30 Ko. Mettez à jour le framework (v2.20.1 ou plus récente), ou générez le corps du mail avec un environnement Twig dédié :

    ```php
    $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(ConfigCore::getConfig('twig_path')));
    $html = $twig->render($template, $context);
    ```

Ajoutez le troisième envoi au controller de test :

```diff
+        // 3. Format HTML avec la couche vue (Twig)
+        $mailService->sendTemplate(
+            'camille.martin@exemple.fr',
+            'Test avec un template Twig',
+            'email/contact.html.twig',
+            ['nom' => 'Camille', 'message' => "Bonjour,\nJe souhaite m'inscrire à l'atelier PHP du mercredi."]
+        );
```

Le mail est mis en forme par le template, et les variables `nom` et `message` sont remplacées :

![Un mail généré par un template Twig dans Mailpit](../assets/c7678aa048a6ecb94f6b916df0ab3962_MD5-28dfaacc.jpeg)

### Les trois formats côte à côte

| Format | Méthode | Contenu du mail | Quand l'utiliser |
|--------|---------|-----------------|------------------|
| Texte | `sendText()` | `->text()` | Message court, notification technique, mail interne |
| HTML | `sendHtml()` | `->html()` + `->text()` | Petit contenu mis en forme, écrit dans le code |
| HTML avec Twig | `sendTemplate()` | Template Twig => `sendHtml()` | La plupart des mails d'une application : la présentation est dans la vue, séparée du code |

??? example "Le service MailService complet"

    ```php
    <?php

    namespace Service;

    use Studoo\EduFramework\Core\ConfigCore;
    use Studoo\EduFramework\Core\View\TwigCore;
    use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
    use Symfony\Component\Mailer\Mailer;
    use Symfony\Component\Mailer\Transport;
    use Symfony\Component\Mime\Address;
    use Symfony\Component\Mime\Email;
    use Twig\Error\Error;

    class MailService
    {
        private Mailer $mailer;

        public function __construct()
        {
            // Le serveur SMTP est lu dans la variable MAILER_DSN du fichier .env
            $transport = Transport::fromDsn(ConfigCore::getEnv('MAILER_DSN'));
            $this->mailer = new Mailer($transport);
        }

        /**
         * Crée un mail avec l'expéditeur de l'application, le destinataire et l'objet
         *
         * @param string $to Adresse du destinataire
         * @param string $subject Objet du mail
         */
        private function createEmail(string $to, string $subject): Email
        {
            return (new Email())
                ->from(new Address('no-reply@edu-framework.local', 'Edu Framework'))
                ->to($to)
                ->subject($subject);
        }

        /**
         * Envoie un mail au format texte
         *
         * @param string $to Adresse du destinataire
         * @param string $subject Objet du mail
         * @param string $text Contenu du mail, sans mise en forme
         * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
         */
        public function sendText(string $to, string $subject, string $text): void
        {
            $email = $this->createEmail($to, $subject)
                ->text($text);

            $this->mailer->send($email);
        }

        /**
         * Envoie un mail au format HTML, accompagné de sa version texte
         *
         * @param string $to Adresse du destinataire
         * @param string $subject Objet du mail
         * @param string $html Contenu du mail en HTML
         * @param string|null $attachment Chemin d'un fichier à joindre
         * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
         */
        public function sendHtml(string $to, string $subject, string $html, ?string $attachment = null): void
        {
            $email = $this->createEmail($to, $subject)
                ->html($html)
                // Version texte : lue par les messageries qui n'affichent pas le HTML
                ->text(html_entity_decode(strip_tags($html), ENT_QUOTES));

            if ($attachment !== null) {
                $email->attachFromPath($attachment);
            }

            $this->mailer->send($email);
        }

        /**
         * Envoie un mail au format HTML dont le contenu est généré par un template Twig (couche vue)
         *
         * @param string $to Adresse du destinataire
         * @param string $subject Objet du mail
         * @param string $template Template Twig du corps du mail (Exemple : email/contact.html.twig)
         * @param array<string, mixed> $context Variables transmises au template
         * @param string|null $attachment Chemin d'un fichier à joindre
         * @throws TransportExceptionInterface Le serveur SMTP est injoignable ou refuse le mail
         * @throws Error Le template Twig est introuvable ou contient une erreur
         */
        public function sendTemplate(string $to, string $subject, string $template, array $context = [], ?string $attachment = null): void
        {
            $html = TwigCore::getEnvironment()->render($template, $context);

            $this->sendHtml($to, $subject, $html, $attachment);
        }
    }
    ```

## Étape 5 : le formulaire de contact

Le formulaire de contact utilise le format le plus courant : **HTML avec Twig**, et le template `email/contact.html.twig` de l'étape 4.

L'arborescence de l'application à la fin de cette étape :

``` hl_lines="4 5 7 11 12 13 14"
├── app
│   ├── Controller
│   │   ├── ...
│   │   ├── ContactController.php
│   │   └── MailTestController.php
│   ├── Service
│   │   └── MailService.php
│   └── Template
│       ├── base.html.twig
│       ├── ...
│       ├── contact
│       │   └── index.html.twig
│       └── email
│           └── contact.html.twig
```

### Le déroulement de l'envoi

```mermaid
sequenceDiagram
    autonumber
    actor V as Visiteur
    participant C as ContactController
    participant S as MailService
    participant T as TwigCore (vue)
    participant M as Mailpit

    V->>C: POST /contact (nom, e-mail, message, jeton CSRF)
    C->>C: Vérifie le jeton CSRF et les champs
    C->>S: sendTemplate(e-mail, objet, email/contact.html.twig, nom et message)
    S->>T: render(email/contact.html.twig)
    T-->>S: HTML du mail
    S->>M: Dialogue SMTP (MAIL FROM, RCPT TO, DATA)
    alt Mailpit accepte le mail
        M-->>S: 250 Ok
        C-->>V: Page avec « Votre message a été envoyé »
    else Mailpit injoignable
        S-->>C: TransportExceptionInterface
        C-->>V: Page avec « Le mail n'a pas pu être envoyé »
    end
```

### Le controller ContactController

Créez `app/Controller/ContactController.php`. La route est déclarée avec l'attribut `#[Route]`, en `GET` (afficher le formulaire) et `POST` (l'envoyer) :

```php
<?php

namespace Controller;

use Service\MailService;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Exception\ErrorHttpStatusException;
use Studoo\EduFramework\Core\View\TwigCore;
use Studoo\EduRoute\Attribute\Route;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactController
{
    #[Route('/contact', methods: ['GET', 'POST'], name: 'contact')]
    public function index(Request $request): string|null
    {
        $message = null;
        $erreur  = null;

        if ($request->getHttpMethod() === 'POST') {
            if ($request->isCsrfTokenValid('contact') === false) {
                throw new ErrorHttpStatusException('Jeton CSRF invalide ou expiré', 403);
            }

            $nom   = trim((string) $request->get('nom'));
            $email = trim((string) $request->get('email'));
            $texte = trim((string) $request->get('message'));

            if ($nom === '' || $texte === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $erreur = 'Tous les champs sont obligatoires et l\'adresse e-mail doit être valide';
            } else {
                try {
                    (new MailService())->sendTemplate(
                        $email,
                        'Nous avons bien reçu votre message',
                        'email/contact.html.twig',
                        ['nom' => $nom, 'message' => $texte]
                    );
                    $message = 'Votre message a été envoyé : un e-mail de confirmation vous attend';
                } catch (TransportExceptionInterface $e) {
                    $erreur = 'Le mail n\'a pas pu être envoyé : ' . $e->getMessage();
                }
            }
        }

        return TwigCore::getEnvironment()->render('contact/index.html.twig', [
            'titre'   => 'Nous contacter',
            'message' => $message,
            'erreur'  => $erreur,
        ]);
    }
}
```

!!! warning "Toujours vérifier l'adresse du destinataire"

    `filter_var($email, FILTER_VALIDATE_EMAIL)` refuse une adresse mal formée **avant** de contacter le serveur SMTP. Sans ce contrôle, la méthode `to()` lève une exception `RfcComplianceException` qui n'est pas attrapée par le `catch` et affiche une page d'erreur 500.

### Le template du formulaire

Créez `app/Template/contact/index.html.twig` :

```twig
{% extends "base.html.twig" %}

{% block title %}{{ titre }}{% endblock %}

{% block content %}
    <h1>{{ titre }}</h1>

    {% if message %}
        <p style="color: green">{{ message }}</p>
    {% endif %}
    {% if erreur %}
        <p style="color: red">{{ erreur }}</p>
    {% endif %}

    <form action="{{ getNameToPath('contact') }}" method="post">
        {{ csrf_token('contact') | raw }}
        <p>
            <label for="nom">Nom</label><br>
            <input type="text" id="nom" name="nom" required>
        </p>
        <p>
            <label for="email">E-mail</label><br>
            <input type="email" id="email" name="email" required>
        </p>
        <p>
            <label for="message">Message</label><br>
            <textarea id="message" name="message" rows="5" cols="40" required></textarea>
        </p>
        <input type="submit" value="Envoyer">
    </form>
{% endblock %}
```

### Tester le formulaire

Démarrez l'application (`php bin/edu start` ou `docker compose up -d`) et ouvrez la page `/contact`. Remplissez le formulaire :

![Le formulaire de contact rempli](../assets/screen-mail-form.png)

Cliquez sur **Envoyer** : le message de confirmation s'affiche.

![Le formulaire après l'envoi du mail](../assets/screen-mail-form-sent.png)

L'adresse `camille.martin@exemple.fr` n'existe pas, et ce n'est pas un problème : le mail ne quitte pas votre machine, Mailpit l'a gardé.

## Étape 6 : lire les mails dans Mailpit

### La boîte de réception

Ouvrez [http://localhost:8025](http://localhost:8025){:target="_blank"}. **Tous** les mails envoyés par l'application sont là, quel que soit leur destinataire : les trois mails de test, le mail du formulaire de contact et celui avec une pièce jointe (étape 7).

![La boîte de réception de Mailpit](../assets/screen-mailpit-inbox.png)

Chaque ligne affiche l'expéditeur, le destinataire, l'objet, le début du texte et la taille du mail. Le mail au format texte est le plus léger (657 octets) : il ne contient qu'une seule version du contenu. Le trombone signale un mail avec une pièce jointe.

### Le mail tel que le destinataire le verra

Cliquez sur le mail du formulaire de contact : l'onglet **HTML** l'affiche comme une messagerie. Les icônes à droite des onglets simulent l'affichage sur un téléphone ou une tablette.

![Un mail ouvert dans Mailpit](../assets/screen-mailpit-message.png)

### Les onglets pour vérifier le mail

| Onglet | Ce qu'il montre | À quoi il sert |
|--------|-----------------|----------------|
| **HTML** | Le mail mis en forme | Vérifier le rendu, sur ordinateur, tablette et téléphone |
| **HTML Source** | Le code HTML reçu | Vérifier que les variables Twig ont bien été remplacées |
| **Text** | La version texte | Vérifier la version lue par les messageries sans HTML |
| **Headers** | Les en-têtes du mail | Vérifier l'expéditeur, le destinataire, l'objet, l'encodage |
| **Raw** | Le mail brut, tel qu'il a été transmis après la commande SMTP `DATA` | Comprendre le format d'un mail (MIME) |
| **HTML Check** | La compatibilité du HTML et du CSS avec les messageries | Repérer ce que Gmail, Outlook ou Apple Mail n'afficheront pas |
| **Link Check** | L'état des liens du mail, vérifiés à la demande | Repérer un lien cassé |

Un mail au format texte n'a que les onglets **Text**, **Headers**, **Raw** et **Link Check** (voir l'étape 2).

La version **texte** du mail HTML, générée par `strip_tags()` dans `sendHtml()` :

![L'onglet Text de Mailpit](../assets/screen-mailpit-text.png)

Les **en-têtes** : on y retrouve les valeurs données à l'objet `Email` (`From`, `To`, `Subject`), celles ajoutées par Symfony Mailer (`Date`, `Message-Id`, `Mime-Version`) et par Mailpit à la réception (`Received`, `Return-Path`, qui reprend l'adresse de la commande `MAIL FROM`). L'objet contient un `ç` : il est encodé (`=?utf-8?Q?...?=`) car un en-tête de mail ne contient que des caractères ASCII.

Le `Content-Type` `multipart/alternative` indique que le mail contient **deux versions** du même contenu, HTML et texte : la messagerie affiche celle qu'elle sait lire. Avec une pièce jointe (étape 7), le mail devient `multipart/mixed` :

```mermaid
flowchart TB
    subgraph T ["Mail au format texte"]
        direction TB
        T1["En-têtes<br>Content-Type: text/plain"]
    end
    subgraph H ["Mail au format HTML (étapes 3 et 4)"]
        direction TB
        H0["En-têtes<br>Content-Type: multipart/alternative"] --> H1["Partie text/plain<br>version texte"]
        H0 --> H2["Partie text/html<br>version HTML"]
    end
    subgraph P ["Mail HTML avec pièce jointe (étape 7)"]
        direction TB
        P0["En-têtes<br>Content-Type: multipart/mixed"] --> P1["multipart/alternative<br>texte + HTML"]
        P0 --> P2["Partie text/csv<br>villes.csv"]
    end
    T ~~~ H ~~~ P
```

![L'onglet Headers de Mailpit](../assets/screen-mailpit-headers.png)

L'onglet **HTML Check** donne un score de compatibilité et détaille, balise par balise, les messageries qui ne la prennent pas en charge :

![L'onglet HTML Check de Mailpit](../assets/screen-mailpit-html-check.png)

!!! tip "Faire le ménage"

    Le bouton **Delete all** de la boîte de réception supprime tous les mails. Ils sont aussi effacés à chaque arrêt du conteneur `mailer` (`docker compose stop` ou `down`) : Mailpit les garde dans un fichier temporaire.

## Étape 7 : joindre un fichier

Le paramètre `$attachment` de `sendHtml()` et de `sendTemplate()` reçoit le **chemin** d'un fichier du serveur. Exemple : envoyer l'export des villes au format CSV.

```php
(new MailService())->sendTemplate(
    'prof@exemple.fr',
    'Export des villes',
    'email/export.html.twig',
    [],
    ConfigCore::getConfig('base_path') . 'var/villes.csv'
);
```

Dans Mailpit, le badge **Attachment (1)** et le trombone signalent la pièce jointe ; elle se télécharge en bas du mail :

![Un mail avec une pièce jointe dans Mailpit](../assets/screen-mailpit-attachment.png)

!!! info "Les autres possibilités de l'objet Email"

    | Méthode | Rôle |
    |---------|------|
    | `->cc('adresse')` | Copie visible |
    | `->bcc('adresse')` | Copie cachée |
    | `->replyTo('adresse')` | Adresse utilisée quand le destinataire clique sur *Répondre* |
    | `->priority(Email::PRIORITY_HIGH)` | Priorité du mail |
    | `->attach($contenu, 'nom.pdf')` | Joindre un contenu généré en PHP (sans fichier sur le disque) |

    Voir la [documentation de Symfony Mime](https://symfony.com/doc/current/mailer.html#creating-sending-messages){:target="_blank"}.

## Quand l'envoi échoue

Arrêtez Mailpit (`docker compose stop mailer`) et renvoyez le formulaire : Symfony Mailer ne peut pas ouvrir la connexion SMTP et lève une `TransportExceptionInterface`, attrapée par le controller.

![Le message d'erreur quand Mailpit est arrêté](../assets/screen-mail-error.png)

| Message | Cause | Solution |
|---------|-------|----------|
| `Connection could not be established with host "localhost:1025"` | Mailpit n'est pas démarré, ou n'écoute pas sur ce port | `docker compose up -d mailer`, vérifier `MAILER_SMTP_PORT` |
| `Connection could not be established with host "mailer:1025"` | L'application tourne **hors** Docker avec le DSN de Docker | Mettre `MAILER_DSN="smtp://localhost:1025"` dans le `.env` |
| `The mailer DSN must contain a scheme.` | La variable `MAILER_DSN` est vide ou absente du `.env` | Ajouter `MAILER_DSN="smtp://localhost:1025"` |
| `Class "Symfony\Component\Mailer\Transport" not found` | La bibliothèque n'est pas installée | `composer require symfony/mailer` |
| `Email "..." does not comply with addr-spec of RFC 5322.` | L'adresse du destinataire est mal formée | Valider l'adresse avec `filter_var()` avant l'envoi |

!!! tip "Vérifier la connexion au serveur de mails"

    La [page Environnement](debug-bar.md#la-page-environnement) de la barre de debug (lien **DEV**, ou `/_debug/env`) affiche la stack **Mail** : elle est verte si le serveur SMTP de `MAILER_DSN` répond (elle lit sa bannière `220`), rouge s'il est injoignable, et donne la version de Mailpit.

!!! warning "Ne pas montrer le message technique en production"

    Dans cet exemple, `$e->getMessage()` est affiché pour comprendre l'erreur. En production, affichez un message neutre (« Le mail n'a pas pu être envoyé, réessayez plus tard ») et gardez le détail dans les logs : il révèle l'adresse de votre serveur SMTP.

## En production

Mailpit est un outil de **développement** : en production, `MAILER_DSN` pointe vers un vrai serveur SMTP d'envoi (celui de votre hébergeur, de votre établissement, ou un service d'envoi), en général sur le port `587` avec un identifiant et un mot de passe. Le code ne change pas, seule la variable change :

```dotenv
MAILER_DSN="smtp://utilisateur:mot-de-passe@smtp.exemple.fr:587"
```

Avec [FrankenDeploy](../deploy/index.md), la variable se définit sur le serveur avec une saisie masquée (elle contient un mot de passe) :

```bash
frankendeploy env set prod MAILER_DSN --from-stdin
```

!!! danger "Caractères spéciaux dans le mot de passe"

    Le mot de passe fait partie d'une URL : encodez ses caractères spéciaux (`@` => `%40`, `#` => `%23`, `/` => `%2F`, `?` => `%3F`). Voir [Configurer les variables d'environnement](../deploy/index.md#etape-3-configurer-les-variables-denvironnement).
