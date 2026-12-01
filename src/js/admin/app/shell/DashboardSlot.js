/*WordPress*/
import { __ } from '@wordpress/i18n';
import { Slot } from '@wordpress/components';

/*Components*/
import SectionErrorBoundary from '../../components/SectionErrorBoundary';

/**
 * The name of the dashboard slot. An add-on renders its own cards on the
 * dashboard by registering a plugin whose component returns a `Fill` with this
 * name.
 */
export const DASHBOARD_SLOT = 'gtmkit.dashboard';

/**
 * The place on the dashboard where add-ons render their own cards.
 *
 * The dashboard is built from core's own data, so an add-on that has numbers
 * of its own to show has nowhere to put them without this. Whatever fills the
 * slot is responsible for its own data and its own markup; core only gives it
 * a position and keeps a card that throws from taking the rest of the
 * dashboard down with it. With nothing registered, nothing is rendered.
 *
 * @return {Element} The slot.
 */
const DashboardSlot = () => (
	<SectionErrorBoundary sectionName={ __( 'Dashboard', 'gtm-kit' ) }>
		<Slot name={ DASHBOARD_SLOT }>
			{ ( fills ) =>
				fills.length > 0 ? (
					<div className="gtmkit-mb-6 gtmkit-flex gtmkit-flex-col gtmkit-gap-6">
						{ fills }
					</div>
				) : null
			}
		</Slot>
	</SectionErrorBoundary>
);

export default DashboardSlot;
