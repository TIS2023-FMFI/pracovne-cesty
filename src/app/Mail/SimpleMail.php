<?php

namespace App\Mail;

use App\Support\PublicAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;

/**
 * SimpleMail class to send emails with different templates.
 */
class SimpleMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Label of the button that opens the page the e-mail is about. */
    public const ACTION_LABEL = 'Otvoriť cestu';

    /**
     * Message text.
     *
     * @var string
     */
    public $messageText;

    /**
     * Recipient's e-mail address.
     *
     * @var string
     */
    public $recipient;

    /**
     * The name of the e-mail display template.
     *
     * @var string
     */
    public $viewTemplate;

    /**
     * The subject line of the email.
     *
     * @var string
     */
    public $subjectLine;

    /**
     * Absolute URL of the page the e-mail is about; no button is shown without it.
     *
     * @var string|null
     */
    public $actionUrl;

    /**
     * Creates a new instance of SimpleMail.
     *
     * @param  string  $messageText  Message text.
     * @param  string  $recipient  Email address of the recipient.
     * @param  string  $viewTemplate  The name of the template.
     * @param  string  $subjectLine  The subject line for the email.
     * @param  string|null  $actionUrl  Where the "Otvoriť cestu" button leads, if the e-mail has one.
     */
    public function __construct(string $messageText, string $recipient, string $viewTemplate, string $subjectLine, ?string $actionUrl = null)
    {
        $this->messageText = $messageText;
        $this->recipient = $recipient;
        $this->viewTemplate = $viewTemplate;
        $this->subjectLine = $subjectLine;
        $this->actionUrl = $actionUrl === null ? null : PublicAddress::of($actionUrl);

    }

    /** A mail whose template is later rendered in the language its texts were written in, whoever sends it. */
    public static function inCurrentLanguage(string $messageText, string $recipient, string $viewTemplate, string $subjectLine, ?string $actionUrl = null): self
    {
        return (new self($messageText, $recipient, $viewTemplate, $subjectLine, $actionUrl))->locale(App::getLocale());
    }

    /**
     * Creates an email with the appropriate template, text version and subject line.
     *
     * @return $this
     */
    public function build(): self
    {
        $textTemplate = $this->viewTemplate.'_text';

        return $this->view($this->viewTemplate)
            ->text($textTemplate)
            ->subject($this->subjectLine)
            ->with([
                'messageText' => $this->messageText,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => __(self::ACTION_LABEL),
            ])
            ->to($this->recipient);
    }
}
