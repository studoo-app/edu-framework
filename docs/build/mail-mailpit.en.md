# Sending e-mails with Mailpit

## Introduction

An application sends e-mails: registration confirmation, forgotten password, acknowledgement of a contact form... During development, every test would send a **real** message, maybe to a real person.

[Mailpit](https://mailpit.axllent.org){:target="_blank"} is a **fake mail server** shipped with the framework's Docker services:

- it receives e-mails like a real SMTP server (port `1025`);
- it **never** delivers them to their recipient: it keeps them;
- it displays them in a **web inbox** ([http://localhost:8025](http://localhost:8025){:target="_blank"}).

```mermaid
flowchart LR
    U(["Visitor"]) -->|"POST /contact"| C["ContactController"]
    C -->|"send()"| S["MailService<br>(Symfony Mailer)"]
    S -->|"SMTP localhost:1025"| M[("Mailpit")]
    D(["Developer"]) -->|"http://localhost:8025"| M
```

We are going to build a **contact form** that sends a confirmation e-mail to the person who filled it in:

| Step | What we build | What we learn |
|------|---------------|---------------|
| 1 | The `MailService` service | Connect to an SMTP server with the `MAILER_DSN` variable |
| 2 | The Twig template of the e-mail | Write an HTML e-mail and its text version |
| 3 | The `/contact` form | Send the e-mail from a controller, handle a failed sending |
| 4 | Nothing: we observe | Read the e-mail, its headers and its compatibility in Mailpit |
| 5 | An attachment | Attach a file to an e-mail |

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
     * Sends an HTML e-mail built from a Twig template
     *
     * @param string $to Recipient address
     * @param string $subject Subject of the e-mail
     * @param string $template Twig template of the e-mail body (Example: email/contact.html.twig)
     * @param array<string, mixed> $context Variables passed to the template
     * @param string|null $attachment Path of a file to attach
     * @throws TransportExceptionInterface The SMTP server is unreachable or rejects the e-mail
     * @throws Error The Twig template is missing or contains an error
     */
    public function send(string $to, string $subject, string $template, array $context = [], ?string $attachment = null): void
    {
        // The e-mail body is rendered by Twig, like a page
        $html = TwigCore::getEnvironment()->render($template, $context);

        $email = (new Email())
            ->from(new Address('no-reply@edu-framework.local', 'Edu Framework'))
            ->to($to)
            ->subject($subject)
            ->html($html)
            // Text version: read by mail clients that do not display HTML
            ->text(html_entity_decode(strip_tags($html), ENT_QUOTES));

        if ($attachment !== null) {
            $email->attachFromPath($attachment);
        }

        $this->mailer->send($email);
    }
}
```

Three objects work together:

| Object | Role |
|--------|------|
| `Transport` | The connection to the SMTP server, built from `MAILER_DSN` |
| `Mailer` | The postman: it hands the e-mail over to the transport with `send()` |
| `Email` | The e-mail itself: sender, recipient, subject, content, attachments |

The application tree after steps 1 to 3:

``` hl_lines="4 6 10 11 12 13"
├── app
│   ├── Controller
│   │   ├── ...
│   │   └── ContactController.php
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

!!! info "What about the debug bar?"

    `TwigCore::getEnvironment()->render()` returns the Twig result, without the debug bar: the framework adds it to the **page** sent to the browser, not to renderings. The e-mail therefore does not contain it, even in development.

!!! warning "Project in version v2.20 or earlier"

    Up to v2.20, `render()` added the debug bar to everything it rendered in development (`APP_ENV=dev`): it ended up in the e-mail (its CSS, its JavaScript, its links to the profiler), which grew from 2 KB to more than 30 KB. Update the framework, or render the e-mail body with a dedicated Twig environment:

    ```php
    $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(ConfigCore::getConfig('twig_path')));
    $html = $twig->render($template, $context);
    ```

## Step 2: the e-mail template

The e-mail body is a Twig template, stored in an `email` folder so that it is not mixed up with the pages. Create `app/Template/email/contact.html.twig`:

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

!!! tip "The CSS of an e-mail goes in the style attribute"

    Many mail clients (Gmail, Outlook...) ignore `<style>` tags and external CSS files. Write the CSS **directly on the tags** with the `style` attribute. The *HTML Check* tab of Mailpit (see step 4) shows what will not be displayed.

The `nl2br` filter turns the line breaks of the message into `<br>` tags. Twig **escapes** variables (`<script>` becomes `&lt;script&gt;`): a visitor cannot inject HTML into the e-mail.

## Step 3: the contact form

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
                    (new MailService())->send(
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

## Step 4: read the e-mail in Mailpit

### The inbox

Open [http://localhost:8025](http://localhost:8025){:target="_blank"}. **All** the e-mails sent by the application are there, whatever their recipient:

![The Mailpit inbox](../assets/screen-mailpit-inbox.png)

Each row shows the sender, the recipient, the subject, the beginning of the text and the size of the e-mail. The paperclip marks an e-mail with an attachment (see step 5).

### The e-mail as the recipient will see it

Click the e-mail: the **HTML** tab displays it like a mail client. The icons on the right of the tabs simulate the display on a phone or a tablet.

![An e-mail opened in Mailpit](../assets/screen-mailpit-message.png)

### The tabs to check the e-mail

| Tab | What it shows | What it is for |
|-----|---------------|----------------|
| **HTML** | The formatted e-mail | Check the rendering on a computer, a tablet and a phone |
| **HTML Source** | The HTML code received | Check that the Twig variables were replaced |
| **Text** | The text version | Check the version read by mail clients without HTML |
| **Headers** | The e-mail headers | Check the sender, the recipient, the subject, the encoding |
| **Raw** | The raw e-mail, as it travelled over SMTP | Understand the format of an e-mail (MIME) |
| **HTML Check** | The compatibility of the HTML and CSS with mail clients | Spot what Gmail, Outlook or Apple Mail will not display |
| **Link Check** | The status of the links of the e-mail, checked on demand | Spot a broken link |

The **text** version, generated by `strip_tags()` in `MailService`:

![The Text tab of Mailpit](../assets/screen-mailpit-text.png)

The **headers**: you find the values given to the `Email` object (`From`, `To`, `Subject`), the ones added by Symfony Mailer (`Date`, `Message-Id`, `Mime-Version`) and by Mailpit on reception (`Received`). The subject contains a `ç`: it is encoded (`=?utf-8?Q?...?=`) because an e-mail header only contains ASCII characters.

The `multipart/alternative` `Content-Type` means that the e-mail contains **two versions** of the same content, HTML and text: the mail client displays the one it can read.

![The Headers tab of Mailpit](../assets/screen-mailpit-headers.png)

The **HTML Check** tab gives a compatibility score and details, tag by tag, the mail clients that do not support it:

![The HTML Check tab of Mailpit](../assets/screen-mailpit-html-check.png)

!!! tip "Cleaning up"

    The **Delete all** button of the inbox deletes all the e-mails. They are also erased every time the `mailer` container stops (`docker compose stop` or `down`): Mailpit keeps them in a temporary file.

## Step 5: attach a file

The `$attachment` parameter of `MailService::send()` receives the **path** of a file on the server. Example: send the export of the cities as a CSV file.

```php
(new MailService())->send(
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

Stop Mailpit (`docker compose stop mailer`) and submit the form again: Symfony Mailer cannot reach the SMTP server and throws a `TransportExceptionInterface`, caught by the controller.

![The error message when Mailpit is stopped](../assets/screen-mail-error.png)

| Message | Cause | Solution |
|---------|-------|----------|
| `Connection could not be established with host "localhost:1025"` | Mailpit is not started, or does not listen on this port | `docker compose up -d mailer`, check `MAILER_SMTP_PORT` |
| `Connection could not be established with host "mailer:1025"` | The application runs **outside** Docker with the Docker DSN | Set `MAILER_DSN="smtp://localhost:1025"` in the `.env` |
| `The mailer DSN must contain a scheme.` | The `MAILER_DSN` variable is empty or missing from the `.env` | Add `MAILER_DSN="smtp://localhost:1025"` |
| `Class "Symfony\Component\Mailer\Transport" not found` | The library is not installed | `composer require symfony/mailer` |
| `Email "..." does not comply with addr-spec of RFC 5322.` | The recipient address is malformed | Validate the address with `filter_var()` before sending |

!!! tip "Check the connection to the mail server"

    The [Environment page](debug-bar.md#the-environment-page) of the debug bar (**DEV** link, or `/_debug/env`) shows the **Mail** stack: it is green if the SMTP server of `MAILER_DSN` answers, red if it is unreachable, and gives the Mailpit version.

!!! warning "Do not show the technical message in production"

    In this example, `$e->getMessage()` is displayed to understand the error. In production, display a neutral message ("The e-mail could not be sent, please try again later") and keep the details in the logs: they reveal the address of your SMTP server.

## In production

Mailpit is a **development** tool: in production, `MAILER_DSN` points to a real SMTP server (your hosting provider's, your school's, or a sending service). The code does not change, only the variable does:

```dotenv
MAILER_DSN="smtp://user:password@smtp.example.com:587"
```

With [FrankenDeploy](../deploy/index.md), the variable is set on the server with hidden input (it contains a password):

```bash
frankendeploy env set prod MAILER_DSN --from-stdin
```

!!! danger "Special characters in the password"

    The password is part of a URL: encode its special characters (`@` => `%40`, `#` => `%23`, `/` => `%2F`, `?` => `%3F`). See [Configure the environment variables](../deploy/index.md#step-3-configure-the-environment-variables).
