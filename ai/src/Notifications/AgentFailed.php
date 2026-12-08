<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Notifications;

use Aimeos\Cms\Utils;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;


/**
 * Informs the owner of an agent about a failed run.
 *
 * Queued, so slow mail servers don't block the admin requests and the "cms:agents" command.
 */
class AgentFailed extends Notification implements ShouldQueue
{
    use Queueable;


    /**
     * @param string $name Agent name
     * @param string $error Error message without internal details
     * @param bool $disabled TRUE if the agent was switched off after too many failures
     */
    public function __construct( public string $name, public string $error, public bool $disabled = false )
    {
        $this->onConnection( Utils::queue() )->onQueue( Utils::queueName() );
    }


    /**
     * Returns the delivery channels.
     *
     * @return array<int, string>
     */
    public function via( object $notifiable ) : array
    {
        return ['mail'];
    }


    /**
     * Returns the mail message.
     */
    public function toMail( object $notifiable ) : MailMessage
    {
        $mail = ( new MailMessage() )
            ->error()
            ->subject( __( 'Agent ":name" failed', ['name' => $this->name] ) )
            ->line( __( 'The run of the agent ":name" failed:', ['name' => $this->name] ) )
            ->line( $this->error );

        if( $this->disabled ) {
            $mail->line( __( 'The agent was switched off after too many failed runs in a row.' ) );
        }

        return $mail;
    }
}
