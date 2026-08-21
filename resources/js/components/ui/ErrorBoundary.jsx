import { Component } from 'react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import Button from './Button';

export default class ErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { hasError: false, error: null };
    }

    static getDerivedStateFromError(error) {
        return { hasError: true, error };
    }

    componentDidCatch(error, errorInfo) {
        console.error('ErrorBoundary caught:', error, errorInfo);
    }

    handleReset = () => {
        this.setState({ hasError: false, error: null });
    };

    render() {
        if (this.state.hasError) {
            if (this.props.fallback) {
                return this.props.fallback;
            }

            return (
                <div className="flex flex-col items-center justify-center min-h-[40vh] p-8 text-center">
                    <div className="w-16 h-16 rounded-2xl bg-danger-400/10 flex items-center justify-center mb-4">
                        <AlertTriangle className="w-8 h-8 text-danger-500" />
                    </div>
                    <h2 className="text-xl font-semibold text-surface-900 dark:text-surface-100 mb-2">
                        Đã xảy ra lỗi
                    </h2>
                    <p className="text-surface-500 dark:text-surface-400 mb-6 max-w-md">
                        {this.state.error?.message || 'Có lỗi không mong muốn xảy ra. Vui lòng thử lại.'}
                    </p>
                    <Button
                        variant="primary"
                        icon={RefreshCw}
                        onClick={this.handleReset}
                    >
                        Thử lại
                    </Button>
                </div>
            );
        }

        return this.props.children;
    }
}
