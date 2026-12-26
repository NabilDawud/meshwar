/**
 * How far a small window on the map has to move to be in full view, in pixels. `room` is the part of the map where
 * nothing covers it, and `buttons` are the zoom buttons in the corner at the top left.
 */
export function wayIntoView(box, room, buttons) {
    const y = box.bottom > room.bottom ? room.bottom - box.bottom : Math.max(0, room.top - box.top);
    const left = box.top + y < buttons.bottom ? buttons.right : room.left;
    const x = box.right > room.right ? room.right - box.right : Math.max(0, left - box.left);

    return { x, y };
}
