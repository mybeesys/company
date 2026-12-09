import React, { Component } from 'react';
import ReactDOM from 'react-dom/client';
import './styles.css';
import ExecutiveDashboardView from './ExecutiveDashboardView';
import { DashboardFilterProvider } from './context/DashboardFilterContext';

class RootErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error) {
        return { error };
    }

    render() {
        if (this.state.error) {
            return (
                <div className="ed-page">
                    <div className="ed-card ed-widget-state" role="alert">
                        {this.state.error.message || String(this.state.error)}
                    </div>
                </div>
            );
        }

        return this.props.children;
    }
}

const el = document.getElementById('executive-dashboard-root');
if (el) {
    ReactDOM.createRoot(el).render(
        <RootErrorBoundary>
            <DashboardFilterProvider>
                <ExecutiveDashboardView />
            </DashboardFilterProvider>
        </RootErrorBoundary>
    );
}
