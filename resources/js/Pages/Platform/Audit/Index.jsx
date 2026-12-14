import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import AuditLines from '@/Components/Platform/AuditLines';
import Pager from '@/Components/Platform/Pager';

/** Everything done in the panel, newest first: sign-ins, companies created, suspended or resumed, plans changed. */
export default function AuditIndex({ lines }) {
    return (
        <PlatformLayout title="سجل المنصة" description="يُضاف إليه فقط، ولا يُعدَّل.">
            <div className="sp-card sp-table-wrap">
                <AuditLines lines={lines.data} />
                <Pager page={lines} />
            </div>
        </PlatformLayout>
    );
}

AuditIndex.layout = standalone;
