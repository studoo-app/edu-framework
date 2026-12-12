# Sending e-mails with Mailpit

## Introduction

An application sends e-mails: registration confirmation, forgotten password, acknowledgement of a contact form... During development, every test would send a **real** message, maybe to a real person.

[Mailpit](https://mailpit.axllent.org){:target="_blank"} is a **fake mail server** shipped with the framework's Docker services: it receives the application's e-mails, **never** delivers them to their recipient and displays them in a **web inbox**.

In this page, we are going to:

| Step | What we build | What we learn |
|------|---------------|---------------|
| - | Nothing: we understand | The SMTP protocol, the journey of an e-mail and the place of Mailpit |
| 1 | The `MailService` service | Connect to an SMTP server with the `MAILER_DSN` variable |
| 2 | An e-mail in **text format** | The simplest e-mail: content without formatting |
| 3 | An e-mail in **HTML format** | Format an e-mail, and give it a text version |
| 4 | An HTML e-mail with the **view layer (Twig)** | Write the content of the e-mail in a template, like a page |
| 5 | The `/contact` form | Send the e-mail from a controller, handle a failed sending |
| 6 | Nothing: we observe | Read the e-mails, their headers and their compatibility in Mailpit |
| 7 | An attachment | Attach a file to an e-mail |

## How an e-mail is sent: the SMTP protocol

### The journey of an e-mail

An e-mail does not go straight from the application to the recipient's mailbox. It travels from server to server, like a letter goes through several post offices:

```mermaid
flowchart LR
    A["PHP application<br>(SMTP client)"] -->|"SMTP<br>port 587"| E["Outgoing SMTP server<br>(hosting provider, school)"]
    E -->|"DNS: who receives<br>the e-mails of exemple.fr?"| DNS[("MX record")]
    E -->|"SMTP<br>port 25"| R["Incoming server<br>of exemple.fr"]
    R --> B[("Mailbox<br>of camille.martin")]
    B -->|"IMAP / POP3"| M(["Camille's mail client<br>(Thunderbird, webmail...)"])
```

| Actor | Role | Protocol |
|-------|------|----------|
| **Application** (SMTP client) | Writes the e-mail and hands it over to the outgoing server | SMTP |
| **Outgoing SMTP server** | Checks that the application is allowed to send (username and password), then looks for the recipient's server | SMTP |
| **MX record** | DNS entry that tells which server receives the e-mails of a domain (`exemple.fr`) | DNS |
| **Incoming server** | Accepts the e-mail and drops it into the recipient's mailbox | SMTP |
| **Recipient's mail client** | Reads the e-mails of the mailbox | IMAP or POP3 |

**SMTP** (*Simple Mail Transfer Protocol*) is only used to **send** and carry e-mails. To **read** them, the recipient's mail client uses another protocol: IMAP or POP3. Our application only sends: it only speaks SMTP.

### The SMTP dialogue

SMTP is a **text** protocol: the client sends commands, the server answers with a three-digit code (`2xx`: success, `3xx`: waiting for what comes next, `4xx` and `5xx`: error).

```mermaid
sequenceDiagram
    autonumber
    participant C as Application (SMTP client)
    participant S as SMTP server (Mailpit)

    C->>S: TCP connection (port 1025)
    S-->>C: 220 Service ready
    C->>S: EHLO my-application
    S-->>C: 250 (list of what the server can do)
    C->>S: MAIL FROM no-reply@edu-framework.local
    S-->>C: 250 Ok
    C->>S: RCPT TO camille.martin@exemple.fr
    S-->>C: 250 Ok
    C->>S: DATA
    S-->>C: 354 Send the e-mail, end with a line containing a dot
    C->>S: Headers, empty line, content, then "."
    S-->>C: 250 Ok: e-mail accepted
    C->>S: QUIT
    S-->>C: 221 Closing the connection
```

Here is the same dialogue, as it really happened with Mailpit (`C:` the client, `S:` the server):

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

| Command | Role |
|---------|------|
| `EHLO` | The client introduces itself; the server answers with what it can do (maximum size, authentication...) |
| `MAIL FROM` | The sender's address |
| `RCPT TO` | The recipient's address (one command per recipient) |
| `DATA` | The content of the e-mail: the headers (`From`, `To`, `Subject`...), an empty line, then the text. A line with a single dot ends the e-mail |
| `QUIT` | Closes the connection |

You will never write these commands by hand: the **Symfony Mailer** library takes care of it. But when sending fails, the error message often contains one of these codes.

!!! tip "Replay the dialogue"

    With Mailpit started, you can replay this dialogue with `telnet localhost 1025` (if telnet is installed on your computer): the e-mail appears in the Mailpit inbox.

### The SMTP ports

| Port | Use | Security |
|------|-----|----------|
| `25` | Transport between servers (outgoing server => incoming server) | Often blocked for individuals and hosting providers, against spam |
| `587` | Sending by an application or a mail client (*submission*) | Encrypted connection after the `STARTTLS` command, username and password |
| `465` | Sending by an application or a mail client | Encrypted connection from the start (SMTPS) |
| `1025` | **Mailpit**, in development | Neither encryption nor password: the server can only be reached from your computer |

### The place of Mailpit

In development, Mailpit **replaces the whole chain**: it plays the role of the outgoing SMTP server, keeps the e-mail instead of looking for the recipient's server, and acts as the mail client to read it.

```mermaid
flowchart TB
    subgraph prod ["In production"]
        direction LR
        A1["Application"] -->|"SMTP 587"| E1["Outgoing<br>SMTP server"] -->|"SMTP 25"| R1["Recipient's<br>server"] --> B1(["Recipient's<br>mail client"])
    end
    subgraph dev ["In development"]
        direction LR
        A2["Application"] -->|"SMTP 1025"| M2[("Mailpit")]
        M2 -->|"http://localhost:8025"| D2(["Developer's<br>web inbox"])
    end
    prod ~~~ dev
```

| Role | In production | In development |
|------|---------------|----------------|
| Outgoing SMTP server | The one of your hosting provider, your school or a sending service | **Mailpit** (port `1025`) |
| Delivery to the recipient | The e-mail goes to the recipient's server | **None**: Mailpit keeps the e-mail, whatever the recipient |
| Reading the e-mail | The recipient's mail client | **The Mailpit web interface** (port `8025`) |
| Application configuration | `MAILER_DSN` to the real server | `MAILER_DSN` to Mailpit |

The application code is **the same** in both cases: only the `MAILER_DSN` variable changes. Mailpit is an e-mail *catcher*: you can write to any address, even one that does not exist, without risk.

### MAILER_DSN: the address of the SMTP server

A **DSN** (*Data Source Name*) describes in one line how to reach a service. For an SMTP server:

```text
smtp://username:password@smtp.example.com:587
└──┘   └───────────────┘ └──────────────┘ └─┘
scheme    credentials          host       port
```

With Mailpit, no credentials: `smtp://localhost:1025`.

## Prerequisites

!!! info "Required reading"

    - [Build a form](controller-edu-post.md) and [Protect a form (CSRF)](csrf.md)
    - [Declare a route with #[Route]](route-attribute.md)
    - [Start the services](../installation/start-services.md): Mailpit is a Docker service

### Start Mailpit

The `compose.yaml` file declares the `mailer` service (image `axllent/mailpit`). Start it on its own:

```shell
docker compose up -d mailer
```

or with all the services of the application:

```shell
docker compose up -d
```

Open [http://localhost:8025](http://localhost:8025){:target="_blank"}: the inbox is empty. The address is also shown when hovering the **DEV** block of the [debug bar](debug-bar.md).

### Install the Symfony Mailer library

Edu Framework provides the test server, not the sending of e-mails: we use the [Symfony Mailer](https://symfony.com/doc/current/mailer.html){:target="_blank"} library, which works on its own, without the Symfony framework.

```shell
composer require symfony/mailer
```

!!! tip "Application running in Docker"

    Symfony Mailer needs no PHP extension: the command works on your computer as well as in the container (`docker compose exec frankenphp composer require symfony/mailer`). The `vendor/` folder is shared between both.

### The mail variables

| Variable | Role | Default value |
|----------|------|---------------|
| `MAILER_DSN` | Address of the SMTP server used to send e-mails | `smtp://localhost:1025` |
| `MAILER_SMTP_PORT` | Mailpit SMTP port published on your computer | `1025` |
| `MAILER_UI_PORT` | Port of the Mailpit web interface | `8025` |

The value of `MAILER_DSN` depends on where the application runs:

=== "Local server (php bin/edu start)"

    The application runs on your computer: Mailpit is reachable through the port published on `localhost`. This is the value of the `.env` file:

    ```dotenv
    MAILER_DSN="smtp://localhost:1025"
    ```

=== "Application in Docker"

    The application runs in the `frankenphp` container: `localhost` is the container itself. The `compose.yaml` file therefore replaces the value of the `.env` with the **service name**:

    ```yaml
    MAILER_DSN: smtp://mailer:1025
    ```

    You have nothing to change.

!!! warning "Keep MAILER_DSN and MAILER_SMTP_PORT aligned"

    If you change `MAILER_SMTP_PORT` (for example `1026` because port `1025` is already in use), also change the port of `MAILER_DSN`: `smtp://localhost:1026`.

## Step 1: the MailService service

Rather than writing the sending code in every controller, we group it in a **service**. Create the file `app/Service/MailService.php`:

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
        // The SMTP server is read from the MAILER_DSN variable of the .env file
        $transport = Transport::fromDsn(ConfigCore::getEnv('MAILER_DSN'));
        $this->mailer = new Mailer($transport);
    }

    /**
     * Creates an e-mail with the application's sender, the recipient and the subject
     *
     * @param string $to Recipient address
     * @param string $subject Subject of the e-mail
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

Three objects work together:

```mermaid
flowchart LR
    ENV[".env<br>MAILER_DSN"] -->|"Transport::fromDsn()"| T["Transport<br>(SMTP connection)"]
    E["Email<br>sender, recipient,<br>subject, content"] -->|"send()"| M["Mailer<br>(the postman)"]
    M --> T
    T -->|"SMTP"| MP[("Mailpit")]
```

| Object | Role | In the SMTP dialogue |
|--------|------|----------------------|
| `Transport` | The connection to the SMTP server, built from `MAILER_DSN` | The connection, `EHLO`, `QUIT` |
| `Mailer` | The postman: it hands the e-mail over to the transport with `send()` | `MAIL FROM`, `RCPT TO`, `DATA` |
| `Email` | The e-mail itself: sender, recipient, subject, content, attachments | The content sent after `DATA` |

The `createEmail()` method prepares the part shared by all e-mails. What is left is to give it **content**: this is what steps 2, 3 and 4 do, one per format.

```mermaid
flowchart LR
    CE["createEmail()<br>sender, recipient, subject"]
    ST["Step 2<br>sendText()"] -->|"->text()"| CE
    SH["Step 3<br>sendHtml()"] -->|"->html() + ->text()"| CE
    TW[("Twig template<br>email/*.html.twig")] -->|"render()"| SP["Step 4<br>sendTemplate()"]
    SP -->|"generated HTML"| SH
    CE --> M["Mailer::send()"]
```

## Step 2: an e-mail in text format

The **text** format is the simplest: raw content, no bold, no colour, no clickable link. Every mail client can display it. Add the `sendText()` method to `MailService`:

```php
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

    /**
     * Sends an e-mail in text format
     *
     * @param string $to Recipient address
     * @param string $subject Subject of the e-mail
     * @param string $text Content of the e-mail, without formatting
     * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
     */
    public function sendText(string $to, string $subject, string $text): void
    {
        $email = $this->createEmail($to, $subject)
            ->text($text);

        $this->mailer->send($email);
    }
```

### Test the sending

To try the service, create a test controller `app/Controller/MailTestController.php` with the `/mail/test` route:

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

        // 1. Text format
        $mailService->sendText(
            'camille.martin@exemple.fr',
            'Test au format texte',
            "Bonjour Camille,\n\nCe mail est au format texte : aucune mise en forme.\n\nL'équipe Edu Framework"
        );

        return 'E-mail sent: open Mailpit (http://localhost:8025)';
    }
}
```

Open the `/mail/test` page, then Mailpit. The e-mail has only one content tab, **Text**: the line breaks (`\n`) are kept, nothing is formatted.

![An e-mail in text format in Mailpit](../assets/9bd6f4d9fb6083d0b9d923522eb8805b_MD5.jpeg)<!--markoo:![[Media/mail-mailpit.en/9bd6f4d9fb6083d0b9d923522eb8805b_MD5.jpeg|An e-mail in text format in Mailpit]]-->

!!! warning "A test page, not a production page"

    The `/mail/test` route sends an e-mail on every visit. Delete the controller once your tests are done.

## Step 3: an e-mail in HTML format

The **HTML** format lets you format the e-mail: headings, bold, colours, links, images. Add the `sendHtml()` method:

```php
    /**
     * Sends an e-mail in HTML format, with its text version
     *
     * @param string $to Recipient address
     * @param string $subject Subject of the e-mail
     * @param string $html Content of the e-mail in HTML
     * @param string|null $attachment Path of a file to attach (see step 7)
     * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
     */
    public function sendHtml(string $to, string $subject, string $html, ?string $attachment = null): void
    {
        $email = $this->createEmail($to, $subject)
            ->html($html)
            // Text version: read by mail clients that do not display HTML
            ->text(html_entity_decode(strip_tags($html), ENT_QUOTES));

        if ($attachment !== null) {
            $email->attachFromPath($attachment);
        }

        $this->mailer->send($email);
    }
```

The e-mail contains **two versions** of the same content: the HTML, and a text version obtained by removing the tags (`strip_tags()`) then decoding the special characters (`&#039;` becomes `'` again). Some mail clients do not display HTML, and spam filters distrust an e-mail without a text version.

Add the sending to the test controller:

```diff
         // 1. Text format
         $mailService->sendText(
             ...
         );

+        // 2. HTML format
+        $mailService->sendHtml(
+            'camille.martin@exemple.fr',
+            'Test au format HTML',
+            '<h1>Bonjour Camille,</h1><p>Ce mail est au format <strong>HTML</strong> : il peut être mis en forme.</p><p>L\'équipe Edu Framework</p>'
+        );
```

In Mailpit, the e-mail now has the **HTML** (the formatted e-mail), **HTML Source** and **Text** (the text version) tabs:

![An e-mail in HTML format in Mailpit](../assets/1181c5aa4b74c99dc8c36c22e972d467_MD5.jpeg)<!--markoo:![[Media/mail-mailpit.en/1181c5aa4b74c99dc8c36c22e972d467_MD5.jpeg|An e-mail in HTML format in Mailpit]]-->

Writing HTML in a PHP string quickly becomes unreadable as soon as the e-mail grows, and mixes presentation with code. This is the role of the **view layer**.

## Step 4: an HTML e-mail with the view layer (Twig)

In an [MVC](concept-mvc.md) architecture, the presentation is written in the **view**: a Twig template. An HTML e-mail is a presentation like any other, so it also has its own template.

```mermaid
flowchart TB
    subgraph page ["A page"]
        direction LR
        C1["Controller"] -->|"render('contact/index.html.twig')"| V1[("Twig view")]
        V1 -->|"HTML"| N(["Browser"])
    end
    subgraph mail ["An e-mail"]
        direction LR
        C2["MailService"] -->|"render('email/contact.html.twig')"| V2[("Twig view")]
        V2 -->|"HTML"| SMTP(["SMTP server"])
    end
    page ~~~ mail
```

The same `TwigCore::getEnvironment()->render()` method renders the page and the e-mail: only the destination of the HTML changes.

### The e-mail template

Store the e-mail templates in an `email` folder, so that they are not mixed up with the pages. Create `app/Template/email/contact.html.twig`:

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

The `nl2br` filter turns the line breaks of the message into `<br>` tags. Twig **escapes** variables (`<script>` becomes `&lt;script&gt;`): a visitor cannot inject HTML into the e-mail.

!!! tip "The CSS of an e-mail goes in the style attribute"

    Many mail clients (Gmail, Outlook...) ignore `<style>` tags and external CSS files. Write the CSS **directly on the tags** with the `style` attribute. The *HTML Check* tab of Mailpit (see step 6) shows what will not be displayed.

### The sendTemplate() method

The method renders the HTML with Twig, exactly like a controller renders a page, then hands it over to `sendHtml()`:

```php
use Studoo\EduFramework\Core\View\TwigCore;
use Twig\Error\Error;

    /**
     * Sends an HTML e-mail whose content is rendered by a Twig template (view layer)
     *
     * @param string $to Recipient address
     * @param string $subject Subject of the e-mail
     * @param string $template Twig template of the e-mail body (Example: email/contact.html.twig)
     * @param array<string, mixed> $context Variables passed to the template
     * @param string|null $attachment Path of a file to attach (see step 7)
     * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
     * @throws Error The Twig template is missing or contains an error
     */
    public function sendTemplate(string $to, string $subject, string $template, array $context = [], ?string $attachment = null): void
    {
        $html = TwigCore::getEnvironment()->render($template, $context);

        $this->sendHtml($to, $subject, $html, $attachment);
    }
```

!!! info "What about the debug bar?"

    `TwigCore::getEnvironment()->render()` returns the Twig result, without the debug bar: the framework adds it to the **page** sent to the browser, not to renderings. The e-mail therefore does not contain it, even in development.

!!! warning "Project in version v2.20.0 or earlier"

    Up to v2.20.0, `render()` added the debug bar to everything it rendered in development (`APP_ENV=dev`): it ended up in the e-mail (its CSS, its JavaScript, its links to the profiler), which grew from 2 KB to more than 30 KB. Update the framework (v2.20.1 or later), or render the e-mail body with a dedicated Twig environment:

    ```php
    $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(ConfigCore::getConfig('twig_path')));
    $html = $twig->render($template, $context);
    ```

Add the third sending to the test controller:

```diff
+        // 3. HTML format with the view layer (Twig)
+        $mailService->sendTemplate(
+            'camille.martin@exemple.fr',
+            'Test avec un template Twig',
+            'email/contact.html.twig',
+            ['nom' => 'Camille', 'message' => "Bonjour,\nJe souhaite m'inscrire à l'atelier PHP du mercredi."]
+        );
```

The e-mail is formatted by the template, and the `nom` and `message` variables are replaced:

![An e-mail rendered by a Twig template in Mailpit](../assets/c7678aa048a6ecb94f6b916df0ab3962_MD5.jpeg)<!--markoo:![[Media/mail-mailpit.en/c7678aa048a6ecb94f6b916df0ab3962_MD5.jpeg|An e-mail rendered by a Twig template in Mailpit]]-->

### The three formats side by side

| Format | Method | Content of the e-mail | When to use it |
|--------|--------|-----------------------|----------------|
| Text | `sendText()` | `->text()` | Short message, technical notification, internal e-mail |
| HTML | `sendHtml()` | `->html()` + `->text()` | Small formatted content, written in the code |
| HTML with Twig | `sendTemplate()` | Twig template => `sendHtml()` | Most e-mails of an application: the presentation is in the view, separated from the code |

??? example "The complete MailService service"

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
            // The SMTP server is read from the MAILER_DSN variable of the .env file
            $transport = Transport::fromDsn(ConfigCore::getEnv('MAILER_DSN'));
            $this->mailer = new Mailer($transport);
        }

        /**
         * Creates an e-mail with the application's sender, the recipient and the subject
         *
         * @param string $to Recipient address
         * @param string $subject Subject of the e-mail
         */
        private function createEmail(string $to, string $subject): Email
        {
            return (new Email())
                ->from(new Address('no-reply@edu-framework.local', 'Edu Framework'))
                ->to($to)
                ->subject($subject);
        }

        /**
         * Sends an e-mail in text format
         *
         * @param string $to Recipient address
         * @param string $subject Subject of the e-mail
         * @param string $text Content of the e-mail, without formatting
         * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
         */
        public function sendText(string $to, string $subject, string $text): void
        {
            $email = $this->createEmail($to, $subject)
                ->text($text);

            $this->mailer->send($email);
        }

        /**
         * Sends an e-mail in HTML format, with its text version
         *
         * @param string $to Recipient address
         * @param string $subject Subject of the e-mail
         * @param string $html Content of the e-mail in HTML
         * @param string|null $attachment Path of a file to attach
         * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
         */
        public function sendHtml(string $to, string $subject, string $html, ?string $attachment = null): void
        {
            $email = $this->createEmail($to, $subject)
                ->html($html)
                // Text version: read by mail clients that do not display HTML
                ->text(html_entity_decode(strip_tags($html), ENT_QUOTES));

            if ($attachment !== null) {
                $email->attachFromPath($attachment);
            }

            $this->mailer->send($email);
        }

        /**
         * Sends an HTML e-mail whose content is rendered by a Twig template (view layer)
         *
         * @param string $to Recipient address
         * @param string $subject Subject of the e-mail
         * @param string $template Twig template of the e-mail body (Example: email/contact.html.twig)
         * @param array<string, mixed> $context Variables passed to the template
         * @param string|null $attachment Path of a file to attach
         * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
         * @throws Error The Twig template is missing or contains an error
         */
        public function sendTemplate(string $to, string $subject, string $template, array $context = [], ?string $attachment = null): void
        {
            $html = TwigCore::getEnvironment()->render($template, $context);

            $this->sendHtml($to, $subject, $html, $attachment);
        }
    }
    ```

## Step 5: the contact form

The contact form uses the most common format: **HTML with Twig**, and the `email/contact.html.twig` template of step 4.

The application tree at the end of this step:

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

### How the sending works

```mermaid
sequenceDiagram
    autonumber
    actor V as Visitor
    participant C as ContactController
    participant S as MailService
    participant T as TwigCore (view)
    participant M as Mailpit

    V->>C: POST /contact (name, e-mail, message, CSRF token)
    C->>C: Checks the CSRF token and the fields
    C->>S: sendTemplate(e-mail, subject, email/contact.html.twig, name and message)
    S->>T: render(email/contact.html.twig)
    T-->>S: HTML of the e-mail
    S->>M: SMTP dialogue (MAIL FROM, RCPT TO, DATA)
    alt Mailpit accepts the e-mail
        M-->>S: 250 Ok
        C-->>V: Page with "Votre message a été envoyé"
    else Mailpit unreachable
        S-->>C: TransportExceptionInterface
        C-->>V: Page with "Le mail n'a pas pu être envoyé"
    end
```

### The ContactController controller

Create `app/Controller/ContactController.php`. The route is declared with the `#[Route]` attribute, in `GET` (display the form) and `POST` (send it):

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

!!! warning "Always check the recipient address"

    `filter_var($email, FILTER_VALIDATE_EMAIL)` rejects a malformed address **before** contacting the SMTP server. Without this check, the `to()` method throws an `RfcComplianceException` that is not caught by the `catch` block and displays a 500 error page.

### The form template

Create `app/Template/contact/index.html.twig`:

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

### Test the form

Start the application (`php bin/edu start` or `docker compose up -d`) and open the `/contact` page. Fill in the form:

![The filled-in contact form](../assets/screen-mail-form.png)

Click **Envoyer**: the confirmation message is displayed.

![The form after the e-mail was sent](../assets/screen-mail-form-sent.png)

The address `camille.martin@exemple.fr` does not exist, and that is not a problem: the e-mail never leaves your computer, Mailpit kept it.

## Step 6: read the e-mails in Mailpit

### The inbox

Open [http://localhost:8025](http://localhost:8025){:target="_blank"}. **All** the e-mails sent by the application are there, whatever their recipient: the three test e-mails, the e-mail of the contact form and the one with an attachment (step 7).

![The Mailpit inbox](../assets/screen-mailpit-inbox.png)

Each row shows the sender, the recipient, the subject, the beginning of the text and the size of the e-mail. The text-format e-mail is the lightest (657 bytes): it contains only one version of the content. The paperclip marks an e-mail with an attachment.

### The e-mail as the recipient will see it

Click the e-mail of the contact form: the **HTML** tab displays it like a mail client. The icons on the right of the tabs simulate the display on a phone or a tablet.

![An e-mail opened in Mailpit](../assets/screen-mailpit-message.png)

### The tabs to check the e-mail

| Tab | What it shows | What it is for |
|-----|---------------|----------------|
| **HTML** | The formatted e-mail | Check the rendering on a computer, a tablet and a phone |
| **HTML Source** | The HTML code received | Check that the Twig variables were replaced |
| **Text** | The text version | Check the version read by mail clients without HTML |
| **Headers** | The e-mail headers | Check the sender, the recipient, the subject, the encoding |
| **Raw** | The raw e-mail, as it was sent after the SMTP `DATA` command | Understand the format of an e-mail (MIME) |
| **HTML Check** | The compatibility of the HTML and CSS with mail clients | Spot what Gmail, Outlook or Apple Mail will not display |
| **Link Check** | The status of the links of the e-mail, checked on demand | Spot a broken link |

A text-format e-mail only has the **Text**, **Headers**, **Raw** and **Link Check** tabs (see step 2).

The **text** version of the HTML e-mail, generated by `strip_tags()` in `sendHtml()`:

![The Text tab of Mailpit](../assets/screen-mailpit-text.png)

The **headers**: you find the values given to the `Email` object (`From`, `To`, `Subject`), the ones added by Symfony Mailer (`Date`, `Message-Id`, `Mime-Version`) and by Mailpit on reception (`Received`, `Return-Path`, which repeats the address of the `MAIL FROM` command). The subject contains a `ç`: it is encoded (`=?utf-8?Q?...?=`) because an e-mail header only contains ASCII characters.

The `multipart/alternative` `Content-Type` means that the e-mail contains **two versions** of the same content, HTML and text: the mail client displays the one it can read. With an attachment (step 7), the e-mail becomes `multipart/mixed`:

```mermaid
flowchart TB
    subgraph T ["Text-format e-mail"]
        direction TB
        T1["Headers<br>Content-Type: text/plain"]
    end
    subgraph H ["HTML-format e-mail (steps 3 and 4)"]
        direction TB
        H0["Headers<br>Content-Type: multipart/alternative"] --> H1["text/plain part<br>text version"]
        H0 --> H2["text/html part<br>HTML version"]
    end
    subgraph P ["HTML e-mail with attachment (step 7)"]
        direction TB
        P0["Headers<br>Content-Type: multipart/mixed"] --> P1["multipart/alternative<br>text + HTML"]
        P0 --> P2["text/csv part<br>villes.csv"]
    end
    T ~~~ H ~~~ P
```

![The Headers tab of Mailpit](../assets/screen-mailpit-headers.png)

The **HTML Check** tab gives a compatibility score and details, tag by tag, the mail clients that do not support it:

![The HTML Check tab of Mailpit](../assets/screen-mailpit-html-check.png)

!!! tip "Cleaning up"

    The **Delete all** button of the inbox deletes all the e-mails. They are also erased every time the `mailer` container stops (`docker compose stop` or `down`): Mailpit keeps them in a temporary file.

## Step 7: attach a file

The `$attachment` parameter of `sendHtml()` and `sendTemplate()` receives the **path** of a file on the server. Example: send the export of the cities as a CSV file.

```php
(new MailService())->sendTemplate(
    'prof@exemple.fr',
    'Export des villes',
    'email/export.html.twig',
    [],
    ConfigCore::getConfig('base_path') . 'var/villes.csv'
);
```

In Mailpit, the **Attachment (1)** badge and the paperclip mark the attachment; it can be downloaded at the bottom of the e-mail:

![An e-mail with an attachment in Mailpit](../assets/screen-mailpit-attachment.png)

!!! info "Other features of the Email object"

    | Method | Role |
    |--------|------|
    | `->cc('address')` | Visible copy |
    | `->bcc('address')` | Hidden copy |
    | `->replyTo('address')` | Address used when the recipient clicks *Reply* |
    | `->priority(Email::PRIORITY_HIGH)` | Priority of the e-mail |
    | `->attach($content, 'name.pdf')` | Attach content generated in PHP (no file on disk) |

    See the [Symfony Mime documentation](https://symfony.com/doc/current/mailer.html#creating-sending-messages){:target="_blank"}.

## When sending fails

Stop Mailpit (`docker compose stop mailer`) and submit the form again: Symfony Mailer cannot open the SMTP connection and throws a `TransportExceptionInterface`, caught by the controller.

![The error message when Mailpit is stopped](../assets/screen-mail-error.png)

| Message | Cause | Solution |
|---------|-------|----------|
| `Connection could not be established with host "localhost:1025"` | Mailpit is not started, or does not listen on this port | `docker compose up -d mailer`, check `MAILER_SMTP_PORT` |
| `Connection could not be established with host "mailer:1025"` | The application runs **outside** Docker with the Docker DSN | Set `MAILER_DSN="smtp://localhost:1025"` in the `.env` |
| `The mailer DSN must contain a scheme.` | The `MAILER_DSN` variable is empty or missing from the `.env` | Add `MAILER_DSN="smtp://localhost:1025"` |
| `Class "Symfony\Component\Mailer\Transport" not found` | The library is not installed | `composer require symfony/mailer` |
| `Email "..." does not comply with addr-spec of RFC 5322.` | The recipient address is malformed | Validate the address with `filter_var()` before sending |

!!! tip "Check the connection to the mail server"

    The [Environment page](debug-bar.md#the-environment-page) of the debug bar (**DEV** link, or `/_debug/env`) shows the **Mail** stack: it is green if the SMTP server of `MAILER_DSN` answers (it reads its `220` banner), red if it is unreachable, and gives the Mailpit version.

!!! warning "Do not show the technical message in production"

    In this example, `$e->getMessage()` is displayed to understand the error. In production, display a neutral message ("The e-mail could not be sent, please try again later") and keep the details in the logs: they reveal the address of your SMTP server.

## In production

Mailpit is a **development** tool: in production, `MAILER_DSN` points to a real outgoing SMTP server (your hosting provider's, your school's, or a sending service), usually on port `587` with a username and a password. The code does not change, only the variable does:

```dotenv
MAILER_DSN="smtp://user:password@smtp.example.com:587"
```

With [FrankenDeploy](../deploy/index.md), the variable is set on the server with hidden input (it contains a password):

```bash
frankendeploy env set prod MAILER_DSN --from-stdin
```

!!! danger "Special characters in the password"

    The password is part of a URL: encode its special characters (`@` => `%40`, `#` => `%23`, `/` => `%2F`, `?` => `%3F`). See [Configure the environment variables](../deploy/index.md#step-3-configure-the-environment-variables).
