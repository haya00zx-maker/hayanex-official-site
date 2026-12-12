"""Local SMTP handoff for simulated outbox messages. Never marks a message sent."""
from email import policy
from email.parser import BytesParser
import re
import smtplib
import ssl


def deliver(letter, port, ca):
    recipient = letter['recipient']
    if not re.fullmatch(r'[A-Za-z0-9_.+-]+@example\.invalid', recipient):
        raise ValueError('Synthetic mailbox required')
    raw = letter['message'].encode('ascii')
    mail = BytesParser(policy=policy.strict).parsebytes(raw)
    if (mail.get_all('To') != [recipient] or mail.get_all('From') != ['noreply@example.invalid']
            or any(name in mail for name in ('Bcc', 'Cc', 'Resent-To', 'Resent-Bcc'))
            or mail.get_content_type() != 'text/plain'
            or letter['receipt'] not in mail.get_content()):
        raise ValueError('Unexpected synthetic message')
    context = ssl.create_default_context(cafile=str(ca))
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    try:
        client = smtplib.SMTP_SSL('127.0.0.1', port, local_hostname='localhost',
                                  timeout=5, context=context)
    except ssl.SSLCertVerificationError:
        return 'certificate-error'
    except OSError:
        return 'retry'
    try:
        client.sendmail('noreply@example.invalid', [recipient], raw)
        return 'simulated'
    except smtplib.SMTPRecipientsRefused as exc:
        return 'retry' if 400 <= exc.recipients[recipient][0] < 500 else 'rejected'
    except smtplib.SMTPResponseException as exc:
        return 'retry' if 400 <= exc.smtp_code < 500 else 'rejected'
    except OSError:
        # The server may have accepted DATA before the connection broke.
        return 'unknown'
    finally:
        client.close()
