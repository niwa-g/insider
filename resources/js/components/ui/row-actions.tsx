import { Link, router } from '@inertiajs/react';
import { Eye, Pencil, Trash2 } from 'lucide-react';
import { Button } from './button';

type Props = {
    viewHref?: string;
    editHref?: string;
    deleteHref?: string;
    deleteConfirm?: string;
    onDelete?: () => void;
};

export function RowActions({
    viewHref,
    editHref,
    deleteHref,
    deleteConfirm = 'Are you sure you want to delete this item?',
    onDelete,
}: Props) {
    function handleDelete() {
        if (onDelete) {
            onDelete();
            return;
        }
        if (deleteHref && confirm(deleteConfirm)) {
            router.delete(deleteHref);
        }
    }

    return (
        <div className="flex items-center justify-end gap-1">
            {viewHref && (
                <Button asChild variant="ghost" size="sm" className="h-7 px-2 text-xs">
                    <Link href={viewHref}>
                        <Eye className="h-3.5 w-3.5" />
                        View
                    </Link>
                </Button>
            )}
            {editHref && (
                <Button asChild variant="ghost" size="sm" className="h-7 px-2 text-xs">
                    <Link href={editHref}>
                        <Pencil className="h-3.5 w-3.5" />
                        Edit
                    </Link>
                </Button>
            )}
            {(deleteHref || onDelete) && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="h-7 px-2 text-xs text-destructive hover:text-destructive"
                    onClick={handleDelete}
                >
                    <Trash2 className="h-3.5 w-3.5" />
                    Delete
                </Button>
            )}
        </div>
    );
}
