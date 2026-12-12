export const Notifications = {
    show(message, type = "info", duration = 3500) {
        let container = document.getElementById("notification-container");
        if (!container) {
            container = document.createElement("div");
            container.id = "notification-container";
            Object.assign(container.style, {
                position: "fixed", top: "20px", right: "20px", left: "20px",
                marginLeft: "auto", width: "fit-content", maxWidth: "380px",
                zIndex: "9999", display: "flex", flexDirection: "column", gap: "10px"
            });
            document.body.appendChild(container);
        }
        const colors = {success: "#15803D", error: "#B91C1C", warning: "#92400E", info: "#7355DB"};
        const notification = document.createElement("div");
        notification.textContent = String(message);
        notification.setAttribute("role", type === "error" ? "alert" : "status");
        Object.assign(notification.style, {
            background: colors[type] || colors.info, color: "#FFFFFF", padding: "14px 20px",
            borderRadius: "10px", boxShadow: "0 4px 15px rgba(0,0,0,0.15)",
            fontSize: "14px", lineHeight: "1.5", overflowWrap: "anywhere"
        });
        container.appendChild(notification);
        setTimeout(() => notification.remove(), duration);
    },
    success(message) { this.show(message, "success"); },
    error(message) { this.show(message, "error", 5000); },
    warning(message) { this.show(message, "warning"); },
    info(message) { this.show(message, "info"); }
};
