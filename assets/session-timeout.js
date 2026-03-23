class SessionTimeoutManager {
    constructor() {
        this.timeoutDuration = 10 * 60 * 1000; // 10 minutes in milliseconds
        this.warningTime = 30 * 1000; // 30 seconds warning
        this.lastActivity = Date.now();
        this.timeoutId = null;
        this.warningId = null;
        this.warningShown = false;
        
        console.log('SessionTimeoutManager initialized with', this.timeoutDuration / 1000, 'seconds timeout');
        this.init();
    }
    
    init() {
        this.trackActivity();
        this.resetTimer();
        
        setInterval(() => {
            this.updateServerActivity();
        }, 30000);
    }
    
    trackActivity() {
        const events = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'];
        
        events.forEach(event => {
            document.addEventListener(event, () => {
                this.resetActivity();
            }, true);
        });
    }
    
    resetActivity() {
        this.lastActivity = Date.now();
        this.resetTimer();
        
        if (this.warningShown) {
            this.hideWarning();
        }
    }
    
    resetTimer() {
        if (this.timeoutId) clearTimeout(this.timeoutId);
        if (this.warningId) clearTimeout(this.warningId);
        
        this.warningId = setTimeout(() => {
            this.showWarning();
        }, this.timeoutDuration - this.warningTime);
        
        this.timeoutId = setTimeout(() => {
            this.logout();
        }, this.timeoutDuration);
    }
    
    showWarning() {
        if (this.warningShown) return;
        
        this.warningShown = true;
        
        const modal = document.createElement('div');
        modal.id = 'session-timeout-warning';
        modal.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(4, 8, 13, 0.8);
            backdrop-filter: blur(6px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        `;
        
        const card = document.createElement('div');
        card.style.cssText = `
            background: linear-gradient(135deg, rgba(34, 197, 94, 0.05), rgba(6, 182, 212, 0.04)), rgba(10, 20, 30, 0.92);
            border: 1px solid rgba(148, 163, 184, 0.15);
            border-radius: 20px;
            padding: 30px;
            max-width: 400px;
            text-align: center;
            color: #e5eef7;
        `;
        
        card.innerHTML = `
            <h3 style="margin: 0 0 15px; color: #f59e0b; font-size: 1.3rem;">Session Timeout Warning</h3>
            <p style="margin: 0 0 20px; color: #9db0c3; line-height: 1.6;">
                Your session will expire in <strong id="countdown">30</strong> seconds due to inactivity.
            </p>
            <div style="display: flex; gap: 12px; justify-content: center;">
                <button id="stay-logged-in" style="
                    background: linear-gradient(135deg, #22c55e, #16a34a);
                    color: #03120b;
                    border: none;
                    padding: 12px 20px;
                    border-radius: 12px;
                    font-weight: 700;
                    cursor: pointer;
                ">Stay Logged In</button>
                <button id="logout-now" style="
                    background: rgba(239, 68, 68, 0.12);
                    color: #fecaca;
                    border: 1px solid rgba(239, 68, 68, 0.22);
                    padding: 12px 20px;
                    border-radius: 12px;
                    font-weight: 700;
                    cursor: pointer;
                ">Logout Now</button>
            </div>
        `;
        
        modal.appendChild(card);
        document.body.appendChild(modal);
        
        let seconds = 30;
        const countdownEl = document.getElementById('countdown');
        const countdownInterval = setInterval(() => {
            seconds--;
            if (countdownEl) countdownEl.textContent = seconds.toString();
            
            if (seconds <= 0) {
                clearInterval(countdownInterval);
                this.logout();
            }
        }, 1000);
        
        document.getElementById('stay-logged-in')?.addEventListener('click', () => {
            clearInterval(countdownInterval);
            this.hideWarning();
            this.resetActivity();
        });
        
        document.getElementById('logout-now')?.addEventListener('click', () => {
            clearInterval(countdownInterval);
            this.logout();
        });
    }
    
    hideWarning() {
        const modal = document.getElementById('session-timeout-warning');
        if (modal) {
            modal.remove();
        }
        this.warningShown = false;
    }
    
    logout() {
        const logoutModal = document.createElement('div');
        logoutModal.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(4, 8, 13, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            color: #e5eef7;
            font-family: Arial, sans-serif;
        `;
        
        logoutModal.innerHTML = `
            <div style="text-align: center;">
                <h2 style="color: #f59e0b; margin-bottom: 10px;">Session Expired</h2>
                <p style="color: #9db0c3;">Redirecting to login page...</p>
            </div>
        `;
        
        document.body.appendChild(logoutModal);
        
        setTimeout(() => {
            window.location.href = this.getLogoutUrl();
        }, 2000);
    }
    
    updateServerActivity() {
        fetch(this.getActivityUpdateUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                action: 'update_activity',
                timestamp: Date.now()
            })
        }).catch(() => {
        });
    }
    
    getLogoutUrl() {
        const path = window.location.pathname;
        if (path.includes('/admin/')) {
            return '../logout.php';
        } else if (path.includes('/user/')) {
            return '../logout.php';
        }
        return 'logout.php';
    }
    
    getActivityUpdateUrl() {
        const path = window.location.pathname;
        if (path.includes('/admin/')) {
            return '../update_activity.php';
        } else if (path.includes('/user/')) {
            return '../update_activity.php';
        }
        return 'update_activity.php';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const isAuthenticatedPage = 
        document.body.classList.contains('ud-body') || 
        document.querySelector('.dashboard-shell') || 
        document.querySelector('.admin-panel') ||
        document.querySelector('.dashboard-sidebar') ||
        document.querySelector('.ud-sidebar') ||
        window.location.pathname.includes('/admin/') ||
        window.location.pathname.includes('/user/');
    
    if (isAuthenticatedPage) {
        console.log('Initializing session timeout manager...');
        new SessionTimeoutManager();
    } else {
        console.log('Not an authenticated page, skipping session timeout.');
    }
});