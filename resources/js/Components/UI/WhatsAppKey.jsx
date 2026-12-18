import Icon from '@/Components/UI/Icon';
import { secondaryButtonClass } from '@/Components/UI/SecondaryButton';

/**
 * Opens a WhatsApp chat (a wa.me link) with the message already written, for
 * the person to read and send themselves: the platform never sends it.
 */
export default function WhatsAppKey({ href, children = 'واتساب', className = '', ...props }) {
    return (
        <a href={href} target="_blank" rel="noopener noreferrer" className={`${secondaryButtonClass} ${className}`.trim()} {...props}>
            <Icon name="chat" className="h-4 w-4" />
            {children}
        </a>
    );
}
